import { useMutation, useQuery, useQueryClient, type QueryClient } from '@tanstack/vue-query'
import { computed, readonly, ref, shallowRef, toValue, watch, type MaybeRefOrGetter } from 'vue'
import {
  addCircleMembers,
  createCircle,
  deleteCircle,
  fetchCircleMembers,
  fetchCircleMemberships,
  fetchOwnCircles,
  leaveCircle,
  muteCircle,
  removeCircleMember,
  renameCircle,
  unmuteCircle,
} from '@/api/circles'
import { keys } from '@/api/keys'
import { useSession } from '@/composables/useSession'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { timelineKey } from '@/composables/useTimeline'
import { useToast } from '@/composables/useToast'
import type { Account, Circle } from '@/types/pixelfed'
import { hasNewPosts, mergeCircles, sortCircles, type SeenCircles } from '@/utils/circles'

export interface CircleRef {
  id: string
  name: string
  owner?: Account | null
}

export interface CircleDraft {
  circle: Circle | null
  name: string
  add: string[]
  remove: string[]
}

interface EditorState {
  circle: Circle | null
  onSaved?: (circle: Circle) => void
}

const SEEN_KEY = 'pf:circles-seen'
const RECHECK_AFTER = 10_000

function readSeen(): SeenCircles {
  try {
    const stored: unknown = JSON.parse(localStorage.getItem(SEEN_KEY) ?? 'null')
    if (!stored || typeof stored !== 'object') {
      return {}
    }
    return Object.fromEntries(
      Object.entries(stored as Record<string, unknown>).filter(
        (entry): entry is [string, string] => typeof entry[1] === 'string',
      ),
    )
  } catch {
    return {}
  }
}

const seen = ref<SeenCircles>(readSeen())
const rechecked = new Map<string, number>()
const editor = shallowRef<EditorState | null>(null)
const sheet = shallowRef<CircleRef | null>(null)

function storeSeen(next: SeenCircles) {
  seen.value = next
  try {
    localStorage.setItem(SEEN_KEY, JSON.stringify(next))
  } catch {}
}

function patchList(queryClient: QueryClient, circle: Circle) {
  queryClient.setQueryData<Circle[]>(keys.circleList(), (list) => {
    if (!list) {
      return list
    }
    const found = list.some((item) => item.id === circle.id)
    return sortCircles(found ? list.map((item) => (item.id === circle.id ? circle : item)) : [...list, circle])
  })
}

function dropFromList(queryClient: QueryClient, id: string) {
  queryClient.setQueryData<Circle[]>(keys.circleList(), (list) => list?.filter((item) => item.id !== id))
  queryClient.removeQueries({ queryKey: keys.timeline(timelineKey('circles', id)), exact: true })
  queryClient.removeQueries({ queryKey: keys.circleMembers(id), exact: true })
}

export function useCirclesAvailable() {
  const { config } = useSiteConfig()
  return computed(() => config.value?.features?.circles === true)
}

export function useCircleList(enabled: MaybeRefOrGetter<boolean> = true) {
  const { user } = useSession()
  const available = useCirclesAvailable()

  const query = useQuery({
    queryKey: keys.circleList(),
    queryFn: async () => {
      const [own, joined] = await Promise.all([fetchOwnCircles(), fetchCircleMemberships()])
      return mergeCircles(own, joined)
    },
    enabled: computed(() => !!user.value && available.value && toValue(enabled)),
    staleTime: 60_000,
  })

  const circles = computed(() => query.data.value ?? [])
  const owned = computed(() => circles.value.filter((circle) => circle.is_owner))

  return { query, circles, owned }
}

export function useCircleRefresh(
  id: MaybeRefOrGetter<string | null | undefined>,
  enabled: MaybeRefOrGetter<boolean> = true,
) {
  const { query, circles } = useCircleList(enabled)

  const missing = computed(() => {
    const wanted = toValue(id)
    return (
      !!wanted && toValue(enabled) && query.isSuccess.value && !circles.value.some((circle) => circle.id === wanted)
    )
  })

  watch(
    () => [toValue(id), missing.value] as const,
    ([wanted, absent]) => {
      if (!wanted || !absent || Date.now() - (rechecked.get(wanted) ?? 0) < RECHECK_AFTER) {
        return
      }
      rechecked.set(wanted, Date.now())
      void query.refetch()
    },
    { immediate: true },
  )

  return computed(() => missing.value && query.isFetching.value)
}

export function useCircleSeen() {
  return {
    seen: readonly(seen),
    isNew: (circle: Circle) => hasNewPosts(circle, seen.value),
    markSeen: (circle: Circle) => {
      if (circle.last_status_at && seen.value[circle.id] !== circle.last_status_at) {
        storeSeen({ ...seen.value, [circle.id]: circle.last_status_at })
      }
    },
  }
}

export function useCircleMembers(id: MaybeRefOrGetter<string | null>, enabled: MaybeRefOrGetter<boolean> = true) {
  return useQuery({
    queryKey: computed(() => keys.circleMembers(toValue(id) ?? '')),
    queryFn: () => fetchCircleMembers(toValue(id) as string),
    enabled: computed(() => !!toValue(id) && toValue(enabled)),
    staleTime: 60_000,
  })
}

async function saveCircle(draft: CircleDraft): Promise<{ circle: Circle; skipped: string[] }> {
  if (!draft.circle) {
    const created = await createCircle(draft.name, draft.add)
    return { circle: created, skipped: created.skipped }
  }
  let current: Circle = draft.circle
  if (draft.name !== current.name) {
    current = await renameCircle(current.id, draft.name)
  }
  for (const accountId of draft.remove) {
    current = await removeCircleMember(current.id, accountId)
  }
  if (!draft.add.length) {
    return { circle: current, skipped: [] }
  }
  const added = await addCircleMembers(current.id, draft.add)
  return { circle: added, skipped: added.skipped }
}

export function useSaveCircle() {
  const queryClient = useQueryClient()

  return useMutation({
    mutationFn: saveCircle,
    onSuccess: ({ circle }) => {
      patchList(queryClient, circle)
      queryClient.invalidateQueries({ queryKey: keys.circleMembers(circle.id), exact: true })
    },
    onSettled: () => {
      queryClient.invalidateQueries({ queryKey: keys.circleList(), exact: true })
    },
  })
}

export function useCircleActions() {
  const queryClient = useQueryClient()
  const toast = useToast()

  const mute = useMutation({
    mutationFn: (circle: Circle) => (circle.muted ? unmuteCircle(circle.id) : muteCircle(circle.id)),
    onSuccess: (circle) => patchList(queryClient, circle),
  })

  const leave = useMutation({
    mutationFn: (circle: Circle) => leaveCircle(circle.id),
    onSuccess: (_, circle) => {
      dropFromList(queryClient, circle.id)
      toast.show({ message: `You left ${circle.name}.`, icon: 'exit-outline' })
    },
  })

  const remove = useMutation({
    mutationFn: (circle: Circle) => deleteCircle(circle.id),
    onSuccess: (_, circle) => {
      dropFromList(queryClient, circle.id)
      toast.show({ message: `${circle.name} was deleted.`, icon: 'trash-outline' })
    },
  })

  return { mute, leave, remove }
}

export function useCircleDialogs() {
  return {
    editor: computed(() => editor.value),
    sheet: computed(() => sheet.value),
    openEditor: (circle: Circle | null = null, onSaved?: (circle: Circle) => void) => {
      editor.value = { circle, onSaved }
    },
    closeEditor: () => {
      editor.value = null
    },
    openSheet: (circle: CircleRef) => {
      sheet.value = circle
    },
    closeSheet: () => {
      sheet.value = null
    },
  }
}
