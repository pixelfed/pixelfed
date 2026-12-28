<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import PosterPhoto from '@/components/every-color/PosterPhoto.vue'
import PosterText from '@/components/every-color/PosterText.vue'
import { useCardCopy } from '@/composables/useCardCopy'
import { usePosterFormat } from '@/composables/usePosterFormat'
import { usePosterStage } from '@/composables/usePosterStage'
import type { StoriesCard } from '@/types/yearReview'
import { spread, vivid } from '@/utils/everyColor'

const MAX_BLADES = 61

const props = defineProps<{ card: StoriesCard; stripes: string[] }>()

const { t } = useI18n()
const { count } = usePosterFormat()
const copy = useCardCopy()
const stage = usePosterStage()

const blades = computed(() => {
  const total = Math.min(props.card.total, MAX_BLADES)
  const sweep = stage.tall ? 180 : 165
  return spread(props.stripes, total).map((color, index) => ({
    backgroundColor: vivid(color),
    transform: `rotate(${(-92 + (index * sweep) / Math.max(1, total - 1)).toFixed(1)}deg)`,
  }))
})
const blade =
  'every-color-fan absolute left-[72cqw] w-[11cqw] poster-tall:left-[39cqw] poster-tall:w-[22cqw] poster-tall:h-[51cqh] poster-squat:h-[43cqh]'
</script>

<template>
  <section class="absolute inset-0 bg-[#5d35ab] text-white">
    <span
      v-for="(style, index) in blades"
      :key="index"
      aria-hidden="true"
      class="bottom-[-7cqh] h-[84cqh] rounded-t-xl shadow-[0_0_0_1.5px_rgb(0_0_0/0.16)]"
      :class="blade"
      :style="style"
    />
    <div
      class="bottom-[-4cqh] flex h-[86cqh] rotate-[-8deg] items-start justify-center"
      :class="blade"
      style="transform: rotate(-8deg); rotate: none"
    >
      <div
        class="h-[48cqh] w-[27cqh] shrink-0 overflow-hidden rounded-[14px] bg-[#e32012] shadow-[0_0_0_7px_#fff] poster-tall:h-[67cqw] poster-tall:w-[38cqw] poster-squat:h-[58cqw] poster-squat:w-[33cqw]"
      >
        <PosterPhoto :photo="card.photo" />
      </div>
    </div>
    <div class="absolute top-24 left-10 w-[44cqw] poster-tall:right-5 poster-tall:left-5 poster-tall:w-auto">
      <h2>
        <PosterText
          as="span"
          :lines="1"
          :text="count(card.total)"
          class="block text-[min(25cqw,40cqh)] poster-tall:text-[min(52cqw,22cqh)]"
        />
        <PosterText
          as="span"
          :lines="1"
          :text="t('webui.every_color.cards.stories', card.total)"
          class="mt-3 block text-[min(11.6cqw,19cqh)] poster-tall:text-[min(32cqw,13cqh)]"
        />
      </h2>
      <p class="poster-copy mt-4 max-w-[12em] poster-tall:max-w-none">
        {{ copy.text(card) }}
      </p>
    </div>
  </section>
</template>
