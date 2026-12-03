import { readonly, ref } from 'vue'
import type { MediaFit } from '@/utils/media'

const STORAGE_KEY = 'pf:media-fit'
const DEFAULT_FIT: MediaFit = 'fit'

function read(): MediaFit {
  try {
    const stored = localStorage.getItem(STORAGE_KEY)
    return stored === 'crop' || stored === 'fit' || stored === 'shape' ? stored : DEFAULT_FIT
  } catch {
    return DEFAULT_FIT
  }
}

const fit = ref<MediaFit>(read())

function setFit(value: MediaFit) {
  fit.value = value
  try {
    if (value === DEFAULT_FIT) {
      localStorage.removeItem(STORAGE_KEY)
    } else {
      localStorage.setItem(STORAGE_KEY, value)
    }
  } catch {}
}

export function useMediaFit() {
  return {
    fit: readonly(fit),
    setFit,
  }
}
