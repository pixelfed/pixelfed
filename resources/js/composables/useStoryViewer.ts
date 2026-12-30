import { useInfiniteQuery, useMutation, useQueryClient } from '@tanstack/vue-query'
import { computed, ref, toValue, type MaybeRefOrGetter } from 'vue'
import { keys } from '@/api/keys'
import {
  deleteStory,
  fetchStoryPollVoters,
  fetchStoryViewers,
  markStorySeen,
  replyToStory,
  voteStoryPoll,
} from '@/api/stories'
import { useStories } from '@/composables/useStories'
import { transition } from '@/lib/viewTransition'
import type { StoryCarouselResponse, StoryNode } from '@/types/stories'

const openNodeId = ref<string | null>(null)
const itemIndex = ref(0)
const solo = ref(false)

function firstUnseen(node: StoryNode): number {
  const index = node.stories.findIndex((story) => !story.viewed)
  return index < 0 ? 0 : index
}

export function useStoryViewerState() {
  return {
    isOpen: computed(() => openNodeId.value !== null),
    open: (node: StoryNode, index?: number, only = false) => {
      if (node.stories.length === 0) {
        return
      }
      void transition(
        () => {
          itemIndex.value =
            index === undefined ? firstUnseen(node) : Math.min(Math.max(index, 0), node.stories.length - 1)
          solo.value = only
          openNodeId.value = node.id
        },
        { kind: 'open', heroes: 'click' },
      )
    },
  }
}

export function useStoryViewer() {
  const queryClient = useQueryClient()
  const stories = useStories()

  const nodes = computed(() =>
    (stories.data.value ?? []).filter(
      (node) => node.stories.length > 0 && (!solo.value || node.id === openNodeId.value),
    ),
  )
  const nodeIndex = computed(() => nodes.value.findIndex((node) => node.id === openNodeId.value))
  const node = computed(() => nodes.value[nodeIndex.value] ?? null)
  const item = computed(() => node.value?.stories[itemIndex.value] ?? null)
  const previousNode = computed(() => (nodeIndex.value > 0 ? nodes.value[nodeIndex.value - 1] : null))
  const nextNode = computed(() =>
    nodeIndex.value >= 0 && nodeIndex.value < nodes.value.length - 1 ? nodes.value[nodeIndex.value + 1] : null,
  )

  function dismiss() {
    openNodeId.value = null
    itemIndex.value = 0
    solo.value = false
  }

  function close() {
    if (openNodeId.value === null) {
      return
    }
    void transition(dismiss, { kind: 'close', heroes: 'return' })
  }

  function show(target: StoryNode, index: number) {
    itemIndex.value = index
    openNodeId.value = target.id
  }

  function next() {
    if (!node.value) {
      return
    }
    if (itemIndex.value < node.value.stories.length - 1) {
      itemIndex.value += 1
    } else if (nextNode.value) {
      show(nextNode.value, firstUnseen(nextNode.value))
    } else {
      close()
    }
  }

  function previous() {
    if (itemIndex.value > 0) {
      itemIndex.value -= 1
    } else if (previousNode.value) {
      show(previousNode.value, previousNode.value.stories.length - 1)
    }
  }

  function jump(target: StoryNode) {
    void transition(() => show(target, firstUnseen(target)), { kind: 'swap', heroes: 'click' })
  }

  const seen = useMutation({
    mutationFn: (id: string) => markStorySeen(id),
    onMutate: (id) => {
      queryClient.setQueryData<StoryCarouselResponse>(keys.stories(), (old) => {
        if (!old) {
          return old
        }
        return {
          ...old,
          nodes: old.nodes.map((entry) => {
            if (!entry.stories.some((story) => story.id === id)) {
              return entry
            }
            const updated = entry.stories.map((story) => (story.id === id ? { ...story, viewed: true } : story))
            return { ...entry, stories: updated, hasViewed: updated.every((story) => story.viewed) }
          }),
        }
      })
    },
  })

  const vote = useMutation({
    mutationFn: ({ id, choice }: { id: string; choice: number }) => voteStoryPoll(id, choice),
    onSuccess: (poll, { id }) => {
      queryClient.setQueryData<StoryCarouselResponse>(keys.stories(), (old) => {
        if (!old) {
          return old
        }
        return {
          ...old,
          nodes: old.nodes.map((entry) =>
            entry.stories.some((story) => story.id === id)
              ? { ...entry, stories: entry.stories.map((story) => (story.id === id ? { ...story, poll } : story)) }
              : entry,
          ),
        }
      })
    },
  })

  const reply = useMutation({
    mutationFn: ({ id, text, mediaId }: { id: string; text: string; mediaId?: string }) =>
      replyToStory(id, text, mediaId),
  })

  const remove = useMutation({
    mutationFn: (id: string) => deleteStory(id),
    onSuccess: (_data, id) => {
      const current = node.value
      const remaining = current ? current.stories.filter((story) => story.id !== id) : []

      queryClient.setQueryData<StoryCarouselResponse>(keys.stories(), (old) => {
        if (!old) {
          return old
        }
        return {
          ...old,
          nodes: old.nodes
            .map((entry) => ({ ...entry, stories: entry.stories.filter((story) => story.id !== id) }))
            .filter((entry) => entry.stories.length > 0),
        }
      })

      if (remaining.length === 0) {
        close()
      } else if (itemIndex.value >= remaining.length) {
        itemIndex.value = remaining.length - 1
      }

      queryClient.invalidateQueries({ queryKey: keys.stories() })
      queryClient.invalidateQueries({ queryKey: keys.profiles() })
    },
  })

  return {
    node,
    item,
    itemIndex,
    previousNode,
    nextNode,
    close,
    dismiss,
    next,
    previous,
    jump,
    markSeen: (id: string) => seen.mutate(id),
    reply,
    remove,
    vote,
  }
}

export function useStoryViewers(id: MaybeRefOrGetter<string | null>, enabled: MaybeRefOrGetter<boolean>) {
  return useInfiniteQuery({
    queryKey: computed(() => keys.storyViewers(toValue(id) ?? '')),
    queryFn: ({ pageParam }) => fetchStoryViewers(toValue(id) ?? '', pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: (lastPage) => lastPage.meta?.next_cursor ?? null,
    enabled: computed(() => !!toValue(id) && toValue(enabled)),
    staleTime: 30_000,
  })
}

export function useStoryPollVoters(id: MaybeRefOrGetter<string | null>, enabled: MaybeRefOrGetter<boolean>) {
  return useInfiniteQuery({
    queryKey: computed(() => keys.storyPollVoters(toValue(id) ?? '')),
    queryFn: ({ pageParam }) => fetchStoryPollVoters(toValue(id) ?? '', pageParam),
    initialPageParam: null as string | null,
    getNextPageParam: (lastPage) => lastPage.meta?.next_cursor ?? null,
    enabled: computed(() => !!toValue(id) && toValue(enabled)),
    staleTime: 15_000,
  })
}
