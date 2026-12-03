import { ref, shallowRef } from 'vue'
import type { Status } from '@/types/pixelfed'

const target = shallowRef<Status | null>(null)
const index = ref(0)

export function useMediaViewer() {
  return {
    status: target,
    index,
    open: (status: Status, at = 0) => {
      const post = status.reblog ?? status
      const count = post.media_attachments?.length ?? 0
      if (count === 0) {
        return
      }
      index.value = Math.min(Math.max(at, 0), count - 1)
      target.value = post
    },
    close: () => {
      target.value = null
    },
  }
}
