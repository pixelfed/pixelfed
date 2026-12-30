<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import PosterPhoto from '@/components/every-color/PosterPhoto.vue'
import PosterText from '@/components/every-color/PosterText.vue'
import { usePosterFormat } from '@/composables/usePosterFormat'
import { usePosterStage } from '@/composables/usePosterStage'
import type { CollectionsCard } from '@/types/yearReview'
import { COLLECTION_TURNS, vividAll } from '@/utils/everyColor'

const HEIGHTS = [100, 88, 78, 66]

const props = defineProps<{ card: CollectionsCard }>()

const { t } = useI18n()
const { count } = usePosterFormat()
const stage = usePosterStage()

const swatches = computed(() =>
  props.card.collections.map((collection, index) => ({
    ...collection,
    colors: vividAll(collection.colors),
    style: {
      height: stage.tall ? '100%' : `${HEIGHTS[index]}%`,
      rotate: `${COLLECTION_TURNS[index]}deg`,
      animationDelay: `${index * 0.09}s`,
    },
  })),
)
const columns = computed(() => (stage.tall ? 2 : Math.max(2, swatches.value.length)))
</script>

<template>
  <section class="absolute inset-0 bg-[#1fbdae] text-black">
    <div
      class="absolute inset-x-10 top-[max(37cqh,calc(118px+20cqh))] bottom-[-14px] grid items-end justify-start gap-[26px] poster-tall:inset-x-5 poster-tall:top-[max(33cqh,calc(104px+21cqh))] poster-tall:gap-4"
      :style="{ gridTemplateColumns: `repeat(${columns}, minmax(0, ${stage.tall ? '1fr' : '30cqw'}))` }"
    >
      <div
        v-for="swatch in swatches"
        :key="swatch.id"
        class="every-color-rise flex min-h-0 flex-col bg-white px-3 pt-3"
        :style="swatch.style"
      >
        <div class="h-[15cqh] shrink-0" :style="{ backgroundColor: swatch.colors[0] ?? '#000000' }">
          <PosterPhoto :photo="swatch.photo" />
        </div>
        <div class="px-0.5 py-2.5">
          <PosterText
            v-if="swatch.title"
            as="p"
            plain
            :text="swatch.title"
            class="text-[38px] leading-[0.86] poster-tall:text-[27px]"
          />
          <p class="text-[24px] leading-none poster-tall:text-[20px]">
            {{ t('webui.every_color.cards.posts', { count: count(swatch.count) }, swatch.count) }}
          </p>
        </div>
        <div class="-mx-3 flex min-h-0 flex-1 flex-col">
          <span v-for="color in swatch.colors" :key="color" class="flex-1" :style="{ backgroundColor: color }" />
        </div>
      </div>
    </div>
    <PosterText
      :text="t('webui.every_color.cards.collections', { count: count(card.total) }, card.total)"
      :lines="1"
      :tall-lines="2"
      class="absolute inset-x-10 top-[94px] text-[min(16cqw,25cqh)] poster-tall:inset-x-5 poster-tall:text-[min(21cqw,11cqh)]"
    />
  </section>
</template>
