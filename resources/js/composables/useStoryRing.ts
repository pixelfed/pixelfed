import { useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, toValue, type MaybeRefOrGetter } from 'vue'
import { keys } from '@/api/keys'
import { fetchStoryCarousel } from '@/api/stories'
import { useStoryViewerState } from '@/composables/useStoryViewer'
import type { ProfileStory } from '@/types/pixelfed'
import type { StoryCarouselResponse, StoryNode } from '@/types/stories'

export type StoryRingKind = 'new' | 'seen' | 'own'

export interface StoryRingState {
  kind: StoryRingKind
  count: number
}

function findNode(data: StoryCarouselResponse | undefined, profileId: string): StoryNode | null {
  return data?.nodes?.find((node) => node.profile_id === profileId && node.stories.length > 0) ?? null
}

export function useCachedStories() {
  return useQuery({
    queryKey: keys.stories(),
    queryFn: fetchStoryCarousel,
    enabled: false,
  })
}

export function useOwnStory() {
  const cached = useCachedStories()
  return computed<StoryRingState | null>(() => {
    const node = cached.data.value?.nodes?.find((entry) => entry.is_author && entry.stories.length > 0)
    return node ? { kind: 'own', count: node.stories.length } : null
  })
}

export function useStoryRing(
  profileId: MaybeRefOrGetter<string | null | undefined>,
  fallback?: MaybeRefOrGetter<ProfileStory | null | undefined>,
  own?: MaybeRefOrGetter<boolean>,
) {
  const cached = useCachedStories()

  return computed<StoryRingState | null>(() => {
    const id = toValue(profileId)
    if (!id) {
      return null
    }
    const node = findNode(cached.data.value, id)
    if (node) {
      return { kind: node.is_author ? 'own' : node.hasViewed ? 'seen' : 'new', count: node.stories.length }
    }
    const story = toValue(fallback)
    if (!story || story.count < 1) {
      return null
    }
    return { kind: toValue(own) ? 'own' : story.seen ? 'seen' : 'new', count: story.count }
  })
}

export function useOpenStory() {
  const queryClient = useQueryClient()
  const viewer = useStoryViewerState()

  return async function open(profileId: string): Promise<boolean> {
    let node = findNode(queryClient.getQueryData<StoryCarouselResponse>(keys.stories()), profileId)
    if (!node) {
      const fresh = await queryClient
        .fetchQuery({ queryKey: keys.stories(), queryFn: fetchStoryCarousel, staleTime: 0 })
        .catch(() => undefined)
      node = findNode(fresh, profileId)
    }
    if (!node) {
      return false
    }
    viewer.open(node, undefined, true)
    return true
  }
}
