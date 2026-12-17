import { computed, inject, onBeforeUnmount, provide, ref, type InjectionKey, type Ref } from 'vue'
import type { LocationQuery } from 'vue-router'

interface CommentFocus {
  target: Ref<string | null>
  dimming: Ref<boolean>
  path: Ref<string[]>
}

export interface CommentFocusTarget {
  thread: string
  comment: string
}

const focusKey: InjectionKey<CommentFocus> = Symbol('comment-focus')
const DIM_MS = 3500
const ID = /^\d{1,24}$/

export function focusFromQuery(query: LocationQuery): CommentFocusTarget | null {
  const comment = typeof query.comment === 'string' && ID.test(query.comment) ? query.comment : null
  if (!comment) {
    return null
  }
  const thread = typeof query.thread === 'string' && ID.test(query.thread) ? query.thread : comment
  return { thread, comment }
}

export function withoutFocus(query: LocationQuery): LocationQuery {
  const rest = { ...query }
  delete rest.thread
  delete rest.comment
  return rest
}

export function provideCommentFocus() {
  const target = ref<string | null>(null)
  const dimming = ref(false)
  const path = ref<string[]>([])
  let timer: ReturnType<typeof setTimeout> | undefined

  function start(id: string) {
    clearTimeout(timer)
    target.value = id
    dimming.value = true
    timer = setTimeout(() => {
      dimming.value = false
    }, DIM_MS)
  }

  function stop() {
    clearTimeout(timer)
    dimming.value = false
    target.value = null
    path.value = []
  }

  function setPath(ids: string[]) {
    path.value = ids
  }

  onBeforeUnmount(() => clearTimeout(timer))
  provide(focusKey, { target, dimming, path })

  return { start, stop, setPath }
}

export function useCommentFocus(id: () => string) {
  const focus = inject(focusKey, null)
  const earlierOpen = ref(false)

  function earlier(items: { id: string }[]): number {
    const path = focus?.path.value ?? []
    if (earlierOpen.value || !path.length) {
      return 0
    }
    const index = items.findIndex((item) => path.includes(item.id))
    return index > 2 ? index - 1 : 0
  }

  return {
    dimmed: computed(() => !!focus?.dimming.value && !!focus.target.value && focus.target.value !== id()),
    focused: computed(() => !!focus?.target.value && focus.target.value === id()),
    earlier,
    showEarlier: () => {
      earlierOpen.value = true
    },
  }
}
