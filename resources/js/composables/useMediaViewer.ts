import { ref, shallowRef } from 'vue'
import { transition } from '@/lib/viewTransition'
import type { Status } from '@/types/pixelfed'

export type ViewerPost = Pick<Status, 'id' | 'account' | 'created_at' | 'media_attachments'>

const target = shallowRef<ViewerPost | null>(null)
const index = ref(0)

export function useMediaViewer() {
  return {
    status: target,
    index,
    open: (status: ViewerPost & { reblog?: ViewerPost | null }, at = 0) => {
      const post = status.reblog ?? status
      const count = post.media_attachments?.length ?? 0
      if (count === 0) {
        return
      }
      void transition(
        () => {
          index.value = Math.min(Math.max(at, 0), count - 1)
          target.value = post
        },
        { kind: 'open', heroes: 'click' },
      )
    },
    close: () => {
      if (!target.value) {
        return
      }
      void transition(
        () => {
          target.value = null
        },
        { kind: 'close', heroes: 'return' },
      )
    },
    dismiss: () => {
      target.value = null
    },
  }
}
