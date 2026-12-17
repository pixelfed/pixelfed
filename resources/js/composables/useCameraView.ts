import { useQuery } from '@tanstack/vue-query'
import { computed, ref, toValue, type MaybeRefOrGetter } from 'vue'
import { keys } from '@/api/keys'
import { fetchMediaSettings } from '@/api/settings'
import { useSession } from '@/composables/useSession'
import type { Status } from '@/types/pixelfed'
import type { CameraStyle } from '@/types/settings'
import { hasCamera } from '@/utils/camera'
import { isVideo } from '@/utils/media'

export function useCameraView() {
  const { isAuthenticated } = useSession()

  const query = useQuery({
    queryKey: keys.settings('media'),
    queryFn: fetchMediaSettings,
    enabled: isAuthenticated,
    staleTime: 5 * 60_000,
  })

  const style = computed<CameraStyle | 'off'>(() => {
    const settings = query.data.value
    if (!settings) {
      return 'inline'
    }
    if (settings.camera_mode === 'off' || !settings.camera_view) {
      return 'off'
    }
    return settings.camera_style ?? 'inline'
  })

  return { style, settings: query.data }
}

export function useInlineCamera(status: MaybeRefOrGetter<Status>) {
  const { style } = useCameraView()
  const photo = ref(0)

  const camera = computed(() => {
    if (style.value !== 'inline') {
      return null
    }
    const item = toValue(status).media_attachments?.[photo.value]
    return item && !isVideo(item) && hasCamera(item.camera) ? item.camera : null
  })

  return { photo, camera }
}
