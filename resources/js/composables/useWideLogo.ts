import { computed } from 'vue'
import { useTheme } from '@/composables/useTheme'
import { brand } from '@/lib/brand'

export function useWideLogo(surface: 'page' | 'bar') {
  const { scheme } = useTheme()

  return computed(() => (brand.images.wide?.[surface][scheme.value] ? brand.images.wide : null))
}
