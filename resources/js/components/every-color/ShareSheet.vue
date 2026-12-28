<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import PosterButton from '@/components/every-color/PosterButton.vue'
import PosterText from '@/components/every-color/PosterText.vue'
import { useCardShare } from '@/composables/useCardShare'
import { usePosterStage } from '@/composables/usePosterStage'
import type { YearReviewCard } from '@/types/yearReview'

const props = defineProps<{ card: YearReviewCard; photos: number }>()
const emit = defineEmits<{ feed: []; hide: [] }>()

const { t } = useI18n()
const stage = usePosterStage()
const { image, error, story, storiesOn, storyLabel, saveLabel, postStory, save } = useCardShare(() => props.card)

const note = computed(() =>
  storiesOn.value ? t('webui.every_color.share.text') : t('webui.every_color.share.text_no_stories'),
)
</script>

<template>
  <div
    class="absolute inset-0 flex items-center-safe justify-center gap-[72px] overflow-y-auto px-12 pt-[72px] pb-7 poster-tall:flex-col poster-tall:items-center poster-tall:justify-start poster-tall:gap-5 poster-tall:px-6 poster-tall:pt-[68px] poster-tall:pb-5"
  >
    <div
      class="relative aspect-[9/16] h-[min(100cqh-110px,720px)] shrink-0 overflow-hidden bg-white poster-tall:h-auto poster-tall:max-h-[660px] poster-tall:min-h-[280px] poster-tall:flex-1 poster-tall:shrink"
      :aria-busy="!image && !error"
    >
      <img
        v-if="image"
        :src="image.url"
        :alt="t('webui.every_color.share.preview')"
        class="size-full select-auto"
        data-every-color-preview
      />
    </div>
    <div
      class="flex min-w-0 flex-col items-start gap-4 poster-tall:w-full poster-tall:shrink-0 poster-tall:items-center poster-tall:gap-3"
    >
      <PosterText
        v-if="!stage.tall && stage.height > 520"
        :text="t('webui.every_color.share.heading')"
        class="mb-2.5 text-[min(17cqw,30cqh)]"
      />
      <div class="flex flex-wrap gap-2.5 poster-tall:justify-center">
        <PosterButton
          v-if="storiesOn"
          dark
          :busy="story === 'busy'"
          :disabled="story !== 'idle' || !image"
          data-every-color-post-story
          @click="postStory"
        >
          {{ storyLabel }}
        </PosterButton>
        <PosterButton dark data-every-color-open-feed @click="emit('feed')">
          {{ t('webui.every_color.share.feed') }}
        </PosterButton>
        <PosterButton :disabled="!image" data-every-color-save @click="save">{{ saveLabel }}</PosterButton>
      </div>
      <button v-if="photos" type="button" class="poster-link" data-every-color-hide @click="emit('hide')">
        {{ photos > 1 ? t('webui.every_color.player.hide') : t('webui.every_color.player.hide_this') }}
      </button>
      <p v-if="error" role="alert" class="text-[22px] leading-[1.15]">{{ error }}</p>
      <p v-else class="max-w-[20em] text-[22px] leading-[1.15] text-balance poster-tall:hidden">{{ note }}</p>
    </div>
  </div>
</template>
