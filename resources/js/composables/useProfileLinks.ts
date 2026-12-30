import { useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, ref } from 'vue'
import { keys } from '@/api/keys'
import { fetchLinksSettings, updateLinksSettings } from '@/api/settings'
import type { LinksInput, LinksSettings } from '@/types/settings'

const POLL_MS = 2000
const POLL_FOR_MS = 60_000

export function checking(data: LinksSettings | undefined): boolean {
  return !!data && (data.website.state === 'checking' || data.fields.some((field) => field.state === 'checking'))
}

export function useLinksSettings() {
  const queryClient = useQueryClient()
  const queryKey = keys.settings('links')
  const pollUntil = ref(Date.now() + POLL_FOR_MS)

  const query = useQuery({
    queryKey,
    queryFn: fetchLinksSettings,
    staleTime: 30_000,
    refetchInterval: (q) => (checking(q.state.data) && Date.now() < pollUntil.value ? POLL_MS : false),
  })

  const mutation = useMutation({
    mutationFn: (input: LinksInput) => updateLinksSettings(input),
    onSuccess: (data) => {
      pollUntil.value = Date.now() + POLL_FOR_MS
      queryClient.setQueryData<LinksSettings>(queryKey, data)
      queryClient.invalidateQueries({ queryKey: keys.session() })
      queryClient.invalidateQueries({ queryKey: keys.profiles() })
    },
  })

  return {
    query,
    data: computed(() => query.data.value),
    mutation,
  }
}
