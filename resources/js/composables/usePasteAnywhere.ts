import { onBeforeUnmount, onMounted, toValue, type MaybeRefOrGetter } from 'vue'
import { takePastedImages } from '@/utils/paste'

export function usePasteAnywhere(onImages: (files: File[]) => void, enabled: MaybeRefOrGetter<boolean> = true) {
  function listener(event: ClipboardEvent) {
    if (!toValue(enabled)) {
      return
    }
    const files = takePastedImages(event)
    if (files.length > 0) {
      onImages(files)
    }
  }

  onMounted(() => document.addEventListener('paste', listener))
  onBeforeUnmount(() => document.removeEventListener('paste', listener))
}
