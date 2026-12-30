import { useQueryClient } from '@tanstack/vue-query'
import { computed, ref, shallowRef, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { createStatus, type Visibility } from '@/api/compose'
import { keys } from '@/api/keys'
import { uploadMedia } from '@/api/media'
import { publishStory } from '@/api/stories'
import { useCardImages, type CardImage } from '@/composables/useCardImages'
import { addOwnPost, type OwnFeed } from '@/composables/useOwnPosts'
import { useSiteConfig } from '@/composables/useSiteConfig'
import { FEED_IMAGE, STORY_IMAGE } from '@/lib/everyColorImage'
import { focusParam } from '@/lib/focus'
import { getErrorMessage, getErrorStatus } from '@/lib/http'
import type { Status } from '@/types/pixelfed'
import type { YearReviewCard } from '@/types/yearReview'
import { cardFocus } from '@/utils/everyColor'
import { saveImage } from '@/utils/download'

type Step = 'idle' | 'busy' | 'done'

function reasonFor(error: unknown, fallback: string): string {
  const status = getErrorStatus(error)
  return status !== null && status < 500 ? getErrorMessage(error, fallback) : fallback
}

export function useCardShare(card: () => YearReviewCard) {
  const { t } = useI18n()
  const images = useCardImages()
  const queryClient = useQueryClient()
  const { config } = useSiteConfig()

  const image = shallowRef<CardImage | null>(null)
  const story = ref<Step>('idle')
  const saved = ref(false)
  const error = ref('')
  const storiesOn = computed(() => config.value?.features?.stories === true)

  async function prepare() {
    const wanted = card()
    image.value = null
    error.value = ''
    try {
      const made = await images.make(wanted, STORY_IMAGE)
      if (card() === wanted) {
        image.value = made
      }
    } catch {
      if (card() === wanted) {
        error.value = t('webui.every_color.share.failed')
      }
    }
  }

  watch(
    card,
    () => {
      story.value = images.posted.has(card().type) ? 'done' : 'idle'
      saved.value = false
      void prepare()
    },
    { immediate: true },
  )

  async function postStory() {
    if (!image.value) {
      await prepare()
    }
    if (!image.value || story.value !== 'idle') {
      return
    }
    story.value = 'busy'
    error.value = ''
    const { blob } = image.value
    const body = new FormData()
    body.set('image', blob, images.filename(card(), blob))
    try {
      await publishStory(body)
      story.value = 'done'
      images.posted.add(card().type)
      void queryClient.invalidateQueries({ queryKey: keys.stories() })
      void queryClient.invalidateQueries({ queryKey: keys.profiles() })
    } catch (reason) {
      story.value = 'idle'
      error.value = reasonFor(reason, t('webui.every_color.share.post_failed'))
    }
  }

  async function save() {
    if (!image.value) {
      await prepare()
    }
    if (image.value) {
      saved.value = await saveImage(image.value.blob, images.filename(card(), image.value.blob))
    }
  }

  const storyLabel = computed(() =>
    story.value === 'done'
      ? t('webui.every_color.share.posted')
      : story.value === 'busy'
        ? t('webui.every_color.share.posting')
        : t('webui.every_color.share.story'),
  )
  const saveLabel = computed(() =>
    saved.value ? t('webui.every_color.share.saved') : t('webui.every_color.share.save'),
  )

  return { image, error, story, storiesOn, storyLabel, saveLabel, postStory, save }
}

export function useSetPost() {
  const { t } = useI18n()
  const images = useCardImages()
  const queryClient = useQueryClient()

  const step = ref<Step>('idle')
  const uploading = ref(0)
  const error = ref('')
  const status = shallowRef<Status | null>(null)
  const uploaded = new Map<string, string>()

  async function upload(card: YearReviewCard): Promise<string> {
    const { blob } = await images.make(card, FEED_IMAGE)
    const file = new File([blob], images.filename(card, blob), { type: blob.type })
    const media = await uploadMedia(file, undefined, {
      description: images.alt(card),
      focus: focusParam(cardFocus(card)),
    })
    return String(media.id)
  }

  async function post(cards: YearReviewCard[], caption: string, visibility: Visibility) {
    if (step.value !== 'idle' || cards.length === 0) {
      return
    }
    step.value = 'busy'
    error.value = ''
    try {
      const ids: string[] = []
      for (const [index, card] of cards.entries()) {
        uploading.value = index + 1
        const id = uploaded.get(card.type) ?? (await upload(card))
        uploaded.set(card.type, id)
        ids.push(id)
      }
      const posted = await createStatus({
        status: caption.trim(),
        media_ids: ids,
        visibility,
        sensitive: false,
        comments_disabled: false,
      })
      status.value = posted
      step.value = 'done'
      uploaded.clear()
      const added = addOwnPost(queryClient, posted)
      void queryClient.invalidateQueries({
        queryKey: keys.timelines(),
        predicate: (query) => !added.includes(query.queryKey[keys.timelines().length] as OwnFeed),
      })
      void queryClient.invalidateQueries({ queryKey: keys.accounts() })
    } catch (reason) {
      step.value = 'idle'
      error.value = reasonFor(reason, t('webui.every_color.share.post_failed'))
    }
  }

  return { step, uploading, error, status, post }
}
