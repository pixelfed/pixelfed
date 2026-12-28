<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import PosterText from '@/components/every-color/PosterText.vue'
import { useCardCopy } from '@/composables/useCardCopy'
import { usePosterStage } from '@/composables/usePosterStage'
import type { HoursCard } from '@/types/yearReview'
import { SKY_COLORS } from '@/utils/everyColor'

const props = defineProps<{ card: HoursCard }>()

const { t } = useI18n()
const copy = useCardCopy()
const stage = usePosterStage()

const most = computed(() => Math.max(1, ...props.card.hours))
const highest = (from: number, until: number) => Math.max(...props.card.hours.slice(from, until)) / most.value
const left = computed(() => highest(12, 24) > highest(0, 12))
const crowded = computed(() => Math.min(highest(0, 12), highest(12, 24)) > 0.55)
const limit = computed(() => {
  if (stage.tall) {
    return stage.width / stage.height > 0.5 ? 34 : 45
  }
  return crowded.value ? 40 : 78
})
const bars = computed(() =>
  props.card.hours.map((posts, index) => ({
    height: `${Math.max(0.8, (posts / most.value) * limit.value).toFixed(1)}cqh`,
    backgroundColor: SKY_COLORS[index],
    animationDelay: `${(index * 0.025).toFixed(3)}s`,
  })),
)
</script>

<template>
  <section class="absolute inset-0 bg-[#0e1742] text-white">
    <div aria-hidden="true" class="absolute inset-0 flex items-end">
      <span v-for="(bar, index) in bars" :key="index" class="every-color-up min-w-0 flex-1" :style="bar" />
    </div>
    <div
      class="absolute top-24 w-[52cqw] poster-tall:inset-x-5 poster-tall:w-auto poster-tall:text-left"
      :class="left ? 'left-10' : 'right-10 text-right'"
    >
      <PosterText
        :text="t(`webui.every_color.cards.${card.name}`)"
        class="text-[min(22cqw,34cqh)] poster-tall:text-[min(40cqw,18cqh)]"
      />
      <p class="poster-copy mt-4 max-w-[17em]" :class="left ? '' : 'ml-auto poster-tall:ml-0'">
        {{ copy.text(card) }}
      </p>
    </div>
  </section>
</template>
