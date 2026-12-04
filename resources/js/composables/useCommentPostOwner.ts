import { computed, inject, provide, type ComputedRef, type InjectionKey } from 'vue'

const ownerKey: InjectionKey<ComputedRef<string | null>> = Symbol('comment-post-owner')

export function provideCommentPostOwner(owner: () => string | null) {
  provide(ownerKey, computed(owner))
}

export function useCommentPostOwner(): ComputedRef<string | null> {
  return inject(
    ownerKey,
    computed(() => null),
  )
}
