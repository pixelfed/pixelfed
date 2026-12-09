import { onScopeDispose, ref, toValue, watch, type MaybeRefOrGetter } from 'vue'
import { fetchReplyBackfill, type ReplyBackfill } from '@/api/statuses'

const POLL_MS = 2500
const MAX_POLLS = 48

export function useReplyBackfill(
  id: MaybeRefOrGetter<string>,
  initial: MaybeRefOrGetter<ReplyBackfill | null | undefined>,
  onFound: () => Promise<void> | void,
) {
  const state = ref<ReplyBackfill | null>(null)
  let timer: ReturnType<typeof setTimeout> | undefined
  let run = 0
  let polls = 0

  function stop() {
    clearTimeout(timer)
    timer = undefined
  }

  function schedule(token: number) {
    timer = setTimeout(() => poll(token), POLL_MS)
  }

  async function poll(token: number) {
    polls++
    const next = await fetchReplyBackfill(toValue(id))
      .then((res) => res.backfill)
      .catch(() => null)

    if (token !== run) {
      return
    }

    if (next?.state === 'checking' && polls < MAX_POLLS) {
      state.value = next
      schedule(token)
      return
    }

    if (next?.state !== 'done') {
      state.value = null
      return
    }

    if (next.found > 0) {
      await onFound()
    }

    if (token === run) {
      state.value = next
    }
  }

  watch(
    () => [toValue(id), toValue(initial)] as const,
    ([, value]) => {
      stop()
      run++
      polls = 0
      state.value = value ?? null
      if (value?.state === 'checking') {
        schedule(run)
      }
    },
    { immediate: true },
  )

  onScopeDispose(() => {
    run++
    stop()
  })

  return { state }
}
