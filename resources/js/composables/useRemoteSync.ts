import { useQueryClient } from '@tanstack/vue-query'
import { onBeforeUnmount, ref } from 'vue'
import { fetchCollectionSync } from '@/api/collections'
import { keys } from '@/api/keys'
import type { CollectionSync, CollectionSyncState } from '@/types/pixelfed'

const POLL_MS = 2000
const CHECK_LIMIT_MS = 30_000
const STALL_LIMIT_MS = 20_000
const UPDATED_MS = 4000
const UNCHANGED_MS = 3000

export function useRemoteSync(id: () => string) {
  const queryClient = useQueryClient()
  const state = ref<CollectionSyncState>('idle')
  const resolved = ref(0)
  const total = ref(0)
  const newPosts = ref(0)

  let token = 0
  let started = 0
  let progressed = 0
  let timer: ReturnType<typeof setTimeout> | undefined
  let fadeTimer: ReturnType<typeof setTimeout> | undefined

  function refresh() {
    queryClient.invalidateQueries({ queryKey: keys.collection(id()) })
  }

  function fade(after: number) {
    clearTimeout(fadeTimer)
    fadeTimer = setTimeout(() => {
      state.value = 'idle'
    }, after)
  }

  function apply(next: CollectionSync): boolean {
    const grew = next.resolved > resolved.value
    resolved.value = next.resolved
    total.value = next.total
    newPosts.value = next.new_posts

    if (grew) {
      progressed = Date.now()
      refresh()
    }

    if (next.state === 'checking' || next.state === 'filling') {
      state.value = next.state
      return true
    }

    if (next.state === 'updated' || next.state === 'unchanged') {
      state.value = next.state
      fade(next.state === 'updated' ? UPDATED_MS : UNCHANGED_MS)
      if (next.state === 'updated' && !grew) {
        refresh()
      }
      return false
    }

    state.value = next.state === 'failed' ? 'failed' : 'idle'
    return false
  }

  async function poll(run: number) {
    let next: CollectionSync
    try {
      next = await fetchCollectionSync(id())
    } catch {
      if (run === token) {
        state.value = 'idle'
      }
      return
    }

    if (run !== token) {
      return
    }

    const keepGoing = apply(next)
    const now = Date.now()
    const expired = next.state === 'filling' ? now - progressed > STALL_LIMIT_MS : now - started > CHECK_LIMIT_MS

    if (keepGoing && !expired) {
      timer = setTimeout(() => poll(run), POLL_MS)
    } else if (keepGoing) {
      state.value = 'idle'
    }
  }

  function start(initial: CollectionSync | null | undefined) {
    token++
    clearTimeout(timer)
    clearTimeout(fadeTimer)
    resolved.value = initial?.resolved ?? 0
    total.value = initial?.total ?? 0
    newPosts.value = 0

    if (!initial) {
      state.value = 'idle'
      return
    }

    if (initial.state === 'checking' || initial.state === 'filling') {
      started = Date.now()
      progressed = started
      state.value = initial.state
      const run = token
      timer = setTimeout(() => poll(run), POLL_MS)
      return
    }

    state.value = initial.state === 'failed' ? 'failed' : 'idle'
  }

  onBeforeUnmount(() => {
    token++
    clearTimeout(timer)
    clearTimeout(fadeTimer)
  })

  return { state, resolved, total, newPosts, start }
}
