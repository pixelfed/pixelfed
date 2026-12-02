import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, ref, toValue, type MaybeRefOrGetter } from 'vue'
import { keys } from '@/api/keys'
import { fetchStoryCarousel, publishStory, searchStoryMentions } from '@/api/stories'
import { useStoryViewerState } from '@/composables/useStoryViewer'
import { overlayFields, type Sticker } from '@/utils/storyCanvas'

const isOpen = ref(false)

export function useStoryComposerState() {
  return {
    isOpen: computed(() => isOpen.value),
    open: () => {
      isOpen.value = true
    },
    close: () => {
      isOpen.value = false
    },
  }
}

export function storyFormData(image: Blob, stickers: Sticker[]): FormData {
  const body = new FormData()
  body.set('image', image, 'story.jpg')
  stickers.forEach((sticker, index) => {
    for (const [field, value] of Object.entries(overlayFields(sticker))) {
      body.set(`overlays[${index}][${field}]`, String(value))
    }
  })
  return body
}

export function usePublishStory() {
  const queryClient = useQueryClient()
  const viewer = useStoryViewerState()

  return useMutation({
    mutationFn: ({ image, stickers }: { image: Blob; stickers: Sticker[] }) =>
      publishStory(storyFormData(image, stickers)),
    onSuccess: async () => {
      isOpen.value = false
      const carousel = await queryClient.fetchQuery({
        queryKey: keys.stories(),
        queryFn: fetchStoryCarousel,
        staleTime: 0,
      })
      const own = carousel.nodes?.find((node) => node.is_author)
      if (own && own.stories.length > 0) {
        viewer.open(own, own.stories.length - 1)
      }
    },
  })
}

export function useStoryMentions(query: MaybeRefOrGetter<string>) {
  const term = computed(() => toValue(query).trim().replace(/^@+/, ''))

  return useQuery({
    queryKey: computed(() => keys.storyMentions(term.value)),
    queryFn: () => searchStoryMentions(term.value),
    enabled: computed(() => term.value.length > 0),
    placeholderData: keepPreviousData,
    select: (accounts) => accounts.filter((account) => account.acct && !account.acct.includes('@')),
    staleTime: 60_000,
  })
}
