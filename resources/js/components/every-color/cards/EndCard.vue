<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import ColorStripes from '@/components/every-color/ColorStripes.vue'
import PosterButton from '@/components/every-color/PosterButton.vue'
import PosterText from '@/components/every-color/PosterText.vue'
import { useCardShare } from '@/composables/useCardShare'
import { usePosterFormat } from '@/composables/usePosterFormat'
import { usePosterStage } from '@/composables/usePosterStage'
import type { EndCard } from '@/types/yearReview'
import { posterName, spread, vividAll } from '@/utils/everyColor'

const props = defineProps<{ card: EndCard; stripes: string[]; name: string; year: number }>()
const emit = defineEmits<{ again: []; feed: [] }>()

const { t } = useI18n()
const { count } = usePosterFormat()
const stage = usePosterStage()
const { image, error, story, storiesOn, storyLabel, saveLabel, postStory, save } = useCardShare(() => props.card)

const title = computed(() => posterName(props.name, 0.4))
const split = computed(() => title.value.includes('\n'))
const colors = computed(() => vividAll(spread(props.stripes, Math.min(84, props.stripes.length))))
</script>

<template>
  <section
    class="absolute inset-0 flex items-center justify-center gap-[72px] bg-[#ffd23f] px-12 pt-24 pb-9 text-black poster-tall:flex-col poster-tall:items-center poster-tall:justify-center poster-tall:gap-5 poster-tall:px-6 poster-tall:pt-[84px] poster-tall:pb-5"
  >
    <div
      class="every-color-rise [container-type:size] relative aspect-[9/16] h-[min(78cqh,660px)] shrink-0 overflow-hidden bg-white poster-tall:h-[50cqh] poster-squat:h-[38cqh]"
    >
      <ColorStripes :colors="colors" :low="split ? 31 : 40" :high="split ? 48 : 64" class="absolute inset-0" />
      <div class="absolute inset-x-[6cqw] bottom-[5cqw]">
        <PosterText
          as="p"
          :lines="3"
          :text="title"
          :plain="split"
          class="text-[42cqw]"
          :class="split ? 'leading-[0.9] uppercase' : ''"
        />
        <PosterText as="p" :lines="1" :text="String(year)" class="text-[42cqw]" />
        <p class="mt-[4cqw] flex justify-between gap-[3cqw] text-[8cqw] leading-none">
          <span>{{ t('webui.every_color.cards.photos', { count: count(card.photos) }, card.photos) }}</span>
          <span v-if="card.color">{{ t(`webui.every_color.colors.${card.color}`) }}</span>
          <span>Pixelfed</span>
        </p>
      </div>
    </div>
    <div class="relative z-[6] flex min-w-0 flex-col items-start gap-4 poster-tall:items-center poster-tall:gap-3">
      <PosterText
        v-if="!stage.tall && stage.height > 520"
        :text="t('webui.every_color.cards.end')"
        class="mb-2.5 text-[min(17cqw,30cqh)]"
      />
      <div class="flex flex-wrap gap-2.5 poster-tall:justify-center">
        <PosterButton dark data-every-color-open-feed @click="emit('feed')">
          {{ t('webui.every_color.share.feed') }}
        </PosterButton>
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
        <PosterButton :disabled="!image" data-every-color-save @click="save">{{ saveLabel }}</PosterButton>
      </div>
      <button type="button" class="poster-link" data-every-color-again @click="emit('again')">
        {{ t('webui.every_color.cards.watch_again') }}
      </button>
      <p v-if="error" role="alert" class="text-[22px] leading-[1.15]">{{ error }}</p>
      <p v-else class="text-[22px] leading-[1.15]">{{ t('webui.every_color.cards.end_text') }}</p>
    </div>
  </section>
</template>
