<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import PosterText from '@/components/every-color/PosterText.vue'
import { usePosterFormat } from '@/composables/usePosterFormat'
import { usePosterStage } from '@/composables/usePosterStage'
import type { MonthsCard } from '@/types/yearReview'
import { vividAll } from '@/utils/everyColor'

const TOP = 92

const props = defineProps<{ card: MonthsCard }>()

const { t } = useI18n()
const { count, month, shortMonth } = usePosterFormat()
const stage = usePosterStage()

const zone = computed(() => {
  const size = Math.min(stage.width * (stage.tall ? 0.22 : 0.108), stage.height * (stage.tall ? 0.11 : 0.174))
  return Math.min(6, Math.ceil((size * 1.56 + 32) / ((stage.height - TOP) / 12)))
})
const reach = computed(() => (stage.tall ? 76 : 88))
const most = computed(() => Math.max(1, ...props.card.months.map((item) => item.count)))
const rows = computed(() =>
  props.card.months.map((item, index) => ({
    month: item.month,
    label: item.count ? `${shortMonth(item.month)} ${count(item.count)}` : shortMonth(item.month),
    colors: vividAll(item.colors),
    style: {
      width: `${((item.count / most.value) * reach.value).toFixed(1)}%`,
      animationDelay: `${index * 0.05}s`,
    },
  })),
)
const spare = (from: number, until: number) =>
  100 -
  (stage.tall ? 19 : 11) -
  (Math.max(...props.card.months.slice(from, until).map((item) => item.count)) / most.value) * reach.value
const below = computed(() => spare(12 - zone.value, 12) > spare(0, zone.value))
const room = computed(() => (below.value ? spare(12 - zone.value, 12) : spare(0, zone.value)))
const least = computed(() => (stage.tall ? 40 : 30))
</script>

<template>
  <section class="absolute inset-0 bg-white">
    <ol class="absolute inset-x-0 top-[92px] bottom-0 grid grid-rows-[repeat(12,minmax(0,1fr))]">
      <li v-for="row in rows" :key="row.month" class="flex min-h-0 items-center gap-3">
        <span class="every-color-grow flex h-full" :style="row.style">
          <span
            v-for="(color, index) in row.colors"
            :key="index"
            class="min-w-0 flex-1"
            :style="{ backgroundColor: color }"
          />
        </span>
        <span
          class="text-[clamp(15px,4.4cqh,34px)] leading-none whitespace-nowrap poster-tall:text-[clamp(15px,2.6cqh,24px)]"
        >
          {{ row.label }}
        </span>
      </li>
    </ol>
    <div
      class="absolute right-0 pr-10 pl-4 poster-tall:pr-5"
      :style="{ width: `${Math.min(Math.max(room, least), 62).toFixed(1)}cqw` }"
      :class="[below ? 'bottom-0 pt-4 pb-8' : 'top-[92px] pt-6 pb-4', room < least ? 'bg-white' : '']"
    >
      <PosterText
        :text="t('webui.every_color.cards.months', { month: month(card.peak_month) })"
        class="text-right text-[min(10.8cqw,17.4cqh)] poster-tall:text-[min(22cqw,11cqh)]"
      />
    </div>
  </section>
</template>
