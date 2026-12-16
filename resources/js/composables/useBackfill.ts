import { onScopeDispose, ref, toValue, watch, type MaybeRefOrGetter } from 'vue'
import type { BackfillState } from '@/types/pixelfed'

const POLL_MS = 2500
const MAX_POLLS = 48

export function useBackfill(
  key: MaybeRefOrGetter<string>,
  initial: MaybeRefOrGetter<BackfillState | null | undefined>,
  fetchState: (key: string) => Promise<BackfillState | null>,
  onFound: () => Promise<void> | void,
  onDone?: () => Promise<void> | void,
) {
  const state = ref<BackfillState | null>(null)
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
    const next = await fetchState(toValue(key)).catch(() => null)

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

    if (token !== run) {
      return
    }

    state.value = next
    await onDone?.()
  }

  watch(
    () => [toValue(key), toValue(initial)] as const,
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
