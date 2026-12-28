<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import PosterText from '@/components/every-color/PosterText.vue'
import { usePosterFormat } from '@/composables/usePosterFormat'
import { usePosterStage } from '@/composables/usePosterStage'
import type { HashtagsCard } from '@/types/yearReview'
import { HASHTAG_COLORS, shares } from '@/utils/everyColor'

const HEADER_PX = 66

const props = defineProps<{ card: HashtagsCard }>()

const { t } = useI18n()
const { count } = usePosterFormat()
const stage = usePosterStage()

const header = computed(() => Math.max(9, (HEADER_PX / stage.height) * 100))

const bands = computed(() => {
  const heights = shares(
    props.card.hashtags.map((tag) => tag.count),
    100 - header.value,
    10,
  )
  return props.card.hashtags.map((tag, index) => ({
    name: tag.name,
    count: index ? count(tag.count) : t('webui.every_color.cards.times', { count: count(tag.count) }, tag.count),
    size: `${Math.min(heights[index] * 0.95, 34).toFixed(2)}cqh`,
    countSize: `clamp(22px, ${Math.min(heights[index] * 0.42, 8).toFixed(2)}cqh, 60px)`,
    style: {
      height: `${(heights[index] + (index ? 0 : header.value)).toFixed(2)}cqh`,
      backgroundColor: HASHTAG_COLORS[index % HASHTAG_COLORS.length][0],
      color: HASHTAG_COLORS[index % HASHTAG_COLORS.length][1],
      animationDelay: `${index * 0.09}s`,
    },
  }))
})
</script>

<template>
  <section class="absolute inset-0 flex flex-col bg-white">
    <div
      v-for="band in bands"
      :key="band.name"
      class="every-color-grow flex shrink-0 items-end justify-between gap-5 overflow-hidden px-10 poster-tall:gap-3 poster-tall:px-5"
      :style="band.style"
    >
      <PosterText
        as="p"
        plain
        :lines="1"
        :text="`#${band.name}`"
        class="min-w-0 flex-1 leading-none"
        :style="{ fontSize: band.size }"
      />
      <p class="shrink-0 pb-[1.2cqh] leading-none" :style="{ fontSize: band.countSize }">{{ band.count }}</p>
    </div>
    <h2 class="poster-copy absolute top-[82px] right-10 text-right text-black poster-tall:right-5">
      {{ t('webui.every_color.cards.hashtags') }}
    </h2>
  </section>
</template>
