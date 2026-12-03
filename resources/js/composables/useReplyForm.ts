import { computed, nextTick, ref, toValue, watch, type MaybeRefOrGetter } from 'vue'
import type { CommentThreads } from '@/composables/useCommentThreads'
import { useReply } from '@/composables/useStatus'
import { requireSignIn } from '@/lib/auth'
import { getErrorMessage } from '@/lib/http'
import type { Status } from '@/types/pixelfed'

export function useReplyForm(
  rootId: MaybeRefOrGetter<string>,
  threads: CommentThreads,
  disabled: MaybeRefOrGetter<boolean> = false,
) {
  const reply = useReply(rootId)

  const text = ref('')
  const target = ref<Status | null>(null)
  const input = ref<HTMLInputElement | null>(null)

  const error = computed(() => (reply.error.value ? getErrorMessage(reply.error.value) : ''))
  const pending = computed(() => reply.isPending.value)

  async function focus(comment: Status | null = null) {
    if (!requireSignIn() || toValue(disabled)) {
      return
    }
    target.value = comment
    await nextTick()
    input.value?.focus()
  }

  async function submit() {
    const body = text.value.trim()
    if (!body || reply.isPending.value) {
      return
    }
    const root = toValue(rootId)
    const parentId = target.value?.id ?? root
    const result = await reply.mutateAsync({ parentId, text: body }).catch(() => null)
    if (result) {
      if (parentId !== root) {
        threads.open(parentId)
      }
      text.value = ''
      target.value = null
    }
  }

  watch(
    () => toValue(rootId),
    () => {
      text.value = ''
      target.value = null
      threads.clear()
    },
  )

  return { text, target, input, error, pending, focus, submit }
}
