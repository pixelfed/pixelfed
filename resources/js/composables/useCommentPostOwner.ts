import { computed, inject, provide, type ComputedRef, type InjectionKey } from 'vue'
import type { Account } from '@/types/pixelfed'

const ownerKey: InjectionKey<ComputedRef<string | null>> = Symbol('comment-post-owner')

export interface CommentProtection {
  rootId: string
  owner: string
  account: Account | null
}

const protectionKey: InjectionKey<ComputedRef<CommentProtection | null>> = Symbol('comment-protection')

export function provideCommentPostOwner(owner: () => string | null) {
  provide(ownerKey, computed(owner))
}

export function useCommentPostOwner(): ComputedRef<string | null> {
  return inject(
    ownerKey,
    computed(() => null),
  )
}

export function provideCommentProtection(protection: () => CommentProtection | null) {
  provide(protectionKey, computed(protection))
}

export function useCommentProtection(): ComputedRef<CommentProtection | null> {
  return inject(
    protectionKey,
    computed(() => null),
  )
}
