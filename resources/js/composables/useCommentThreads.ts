import { inject, provide, reactive, type InjectionKey } from 'vue'

export interface CommentThreads {
  isOpen: (id: string) => boolean
  open: (id: string) => void
  close: (id: string) => void
  clear: () => void
}

const threadsKey: InjectionKey<CommentThreads> = Symbol('comment-threads')

function createThreads(): CommentThreads {
  const openIds = reactive(new Set<string>())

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
