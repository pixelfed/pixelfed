import { useQuery } from '@tanstack/vue-query'
import { computed } from 'vue'
import { keys } from '@/api/keys'
import { fetchMediaSettings } from '@/api/settings'
import { useSession } from '@/composables/useSession'

export function useAltRequired() {
  const { isAuthenticated } = useSession()

  const query = useQuery({
    queryKey: keys.settings('media'),
    queryFn: fetchMediaSettings,
    enabled: isAuthenticated,
    staleTime: 5 * 60_000,
  })

  return computed(() => !!query.data.value?.media_descriptions)
}

export function missingAlt(required: boolean, items: { alt: string; photo: boolean }[]): number {
  return required ? items.filter((item) => item.photo && !item.alt.trim()).length : 0
}

export function altHint(missing: number, photos: number, action: string): string {
  if (photos <= 1) {
    return `Add alt text to the photo to ${action}.`
  }
  return missing === 1
    ? `Add alt text to 1 more photo to ${action}.`
    : `Add alt text to ${missing} more photos to ${action}.`
}
