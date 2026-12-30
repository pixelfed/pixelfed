import { computed } from 'vue'
import { useCameraView } from '@/composables/useCameraView'
import type { LicenseView } from '@/types/settings'

export function useLicenseView() {
  const { settings } = useCameraView()
  const view = computed<LicenseView>(() => settings.value?.license_view ?? 'photo')
  return { view }
}
