import { useQuery } from '@tanstack/vue-query'
import { computed } from 'vue'
import { keys } from '@/api/keys'
import { fetchAccessibilitySettings } from '@/api/settings'
import { useMotion } from '@/composables/useMotion'
import { appConfig } from '@/lib/config'

export function useGifPlayback() {
  const { reduced } = useMotion()
  const settings = useQuery({
    queryKey: keys.settings('accessibility'),
    queryFn: fetchAccessibilitySettings,
    staleTime: Infinity,
    retry: false,
    enabled: !appConfig.guest,
  })

  return {
    autoplay: computed(() => !reduced.value && !!settings.data.value?.autoplay_gifs),
    hover: computed(() => !reduced.value),
  }
}
