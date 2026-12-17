import { inject, provide, reactive, ref, type InjectionKey, type Ref } from 'vue'

export interface CommentThreads {
  isOpen: (id: string) => boolean
  open: (id: string) => void
  close: (id: string) => void
  clear: () => void
  flashing: Ref<string | null>
  flash: (id: string) => void
  rootReplies: Ref<number>
}

const threadsKey: InjectionKey<CommentThreads> = Symbol('comment-threads')

function createThreads(): CommentThreads {
  const openIds = reactive(new Set<string>())
  const flashing = ref<string | null>(null)
  const rootReplies = ref(0)
  let timer: ReturnType<typeof setTimeout> | undefined

  return {
    isOpen: (id) => openIds.has(id),
    open: (id) => {
      openIds.add(id)
    },
    close: (id) => {
      openIds.delete(id)
    },
    clear: () => {
      openIds.clear()
    },
    flashing,
    flash: (id) => {
      clearTimeout(timer)
      flashing.value = id
      timer = setTimeout(() => {
        flashing.value = null
      }, 1600)
    },
    rootReplies,
  }
}

export function provideCommentThreads(): CommentThreads {
  const threads = createThreads()
  provide(threadsKey, threads)
  return threads
}

export function useCommentThreads(): CommentThreads {
  return inject(threadsKey, null) ?? createThreads()
}
