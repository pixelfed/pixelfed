import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/vue-query'
import { computed, ref, shallowRef, toValue, type MaybeRefOrGetter } from 'vue'
import { keys } from '@/api/keys'
import { fetchStoryCarousel, publishStory, searchStoryMentions } from '@/api/stories'
import { useStoryViewerState } from '@/composables/useStoryViewer'
import { overlayFields, pollFields, type Sticker, type StoryPollDraft } from '@/utils/storyCanvas'

export type StoryPostKind = 'post' | 'group'

export const STORY_PHOTO_TYPES = ['image/jpeg', 'image/png', 'image/webp']

const isOpen = ref(false)
const sharedPostId = ref<string | null>(null)
const sharedPostKind = ref<StoryPostKind>('post')
const pendingFile = shallowRef<File | null>(null)

export interface StoryPostFields {
  id: string
  kind?: StoryPostKind
  box: { x: number; y: number; w: number; h: number }
}

export function useStoryComposerState() {
  return {
    isOpen: computed(() => isOpen.value),
    sharedPostId: computed(() => sharedPostId.value),
    sharedPostKind: computed(() => sharedPostKind.value),
    open: () => {
      sharedPostId.value = null
      sharedPostKind.value = 'post'
      isOpen.value = true
    },
    openWithFile: (file: File) => {
      sharedPostId.value = null
      sharedPostKind.value = 'post'
      pendingFile.value = file
      isOpen.value = true
    },
    takeFile: (): File | null => {
      const file = pendingFile.value
      pendingFile.value = null
      return file
    },
    openWithPost: (id: string) => {
      sharedPostId.value = id
      sharedPostKind.value = 'post'
      isOpen.value = true
    },
    openWithGroupPost: (id: string) => {
      sharedPostId.value = id
      sharedPostKind.value = 'group'
      isOpen.value = true
    },
    close: () => {
      isOpen.value = false
      sharedPostId.value = null
      pendingFile.value = null
    },
  }
}

export function storyFormData(
  image: Blob,
  stickers: Sticker[],
  post?: StoryPostFields | null,
  poll?: StoryPollDraft | null,
): FormData {
  const body = new FormData()
  body.set('image', image, 'story.jpg')
  if (post) {
    body.set(post.kind === 'group' ? 'group_post_id' : 'post_id', post.id)
    body.set('post_x', String(post.box.x))
    body.set('post_y', String(post.box.y))
    body.set('post_w', String(post.box.w))
    body.set('post_h', String(post.box.h))
  }
  stickers.forEach((sticker, index) => {
    for (const [field, value] of Object.entries(overlayFields(sticker))) {
      body.set(`overlays[${index}][${field}]`, String(value))
    }
  })
  if (poll) {
    for (const [field, value] of Object.entries(pollFields(poll))) {
      if (Array.isArray(value)) {
        value.forEach((option, index) => body.set(`poll[${field}][${index}]`, option))
      } else {
        body.set(`poll[${field}]`, String(value))
      }
    }
  }
  return body
}

export function usePublishStory() {
  const queryClient = useQueryClient()
  const viewer = useStoryViewerState()

  return useMutation({
    mutationFn: ({
      image,
      stickers,
      post,
      poll,
    }: {
      image: Blob
      stickers: Sticker[]
      post?: StoryPostFields | null
      poll?: StoryPollDraft | null
    }) => publishStory(storyFormData(image, stickers, post, poll)),
    onSuccess: async () => {
      isOpen.value = false
      sharedPostId.value = null
      const carousel = await queryClient.fetchQuery({
        queryKey: keys.stories(),
        queryFn: fetchStoryCarousel,
        staleTime: 0,
      })
      queryClient.invalidateQueries({ queryKey: keys.profiles() })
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
