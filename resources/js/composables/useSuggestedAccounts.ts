import { useInfiniteQuery, useMutation, useQueryClient, type InfiniteData } from '@tanstack/vue-query'
import { computed } from 'vue'
import { dismissSuggestion, fetchSuggestedAccounts } from '@/api/accounts'
import { keys } from '@/api/keys'
import type { Paginated } from '@/lib/pagination'
import type { Account } from '@/types/pixelfed'

type SuggestionPages = InfiniteData<Paginated<Account>, string | null>

export function useSuggestedAccounts() {
  const query = useInfiniteQuery({
    queryKey: keys.suggestions(),
    queryFn: ({ pageParam }) => fetchSuggestedAccounts(pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: (last) => last.next,
    staleTime: 5 * 60_000,
  })

  const accounts = computed(() => {
    const seen = new Set<string>()
    return (query.data.value?.pages ?? [])
      .flatMap((page) => page.data)
      .filter((account) => {
        if (seen.has(account.id)) {
          return false
        }
        seen.add(account.id)
        return true
      })
  })

  return { ...query, accounts }
}

export function useDismissSuggestion() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: (id: string) => dismissSuggestion(id),
    onMutate: async (id) => {
      await queryClient.cancelQueries({ queryKey: keys.suggestions() })
      queryClient.setQueryData<SuggestionPages>(keys.suggestions(), (data) =>
        data
          ? {
              ...data,
              pages: data.pages.map((page) => ({
                ...page,
                data: page.data.filter((account) => account.id !== id),
              })),
            }
          : data,
      )
    },
    onError: () => {
      void queryClient.invalidateQueries({ queryKey: keys.suggestions() })
    },
  })
}
