import { useQuery } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import { keys } from '@/api/keys'
import { fetchSitePage } from '@/api/site'
import type { SitePageKey } from '@/types/pixelfed'

export function useSitePage(page: MaybeRefOrGetter<SitePageKey>) {
  return useQuery({
    queryKey: computed(() => keys.sitePage(toValue(page))),
    queryFn: () => fetchSitePage(toValue(page)),
    staleTime: 30 * 60_000,
    retry: false,
  })
}
