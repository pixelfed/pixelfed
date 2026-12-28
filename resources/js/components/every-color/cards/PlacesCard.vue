<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import PosterPhoto from '@/components/every-color/PosterPhoto.vue'
import PosterText from '@/components/every-color/PosterText.vue'
import { useCardCopy } from '@/composables/useCardCopy'
import { usePosterFormat } from '@/composables/usePosterFormat'
import { usePosterStage } from '@/composables/usePosterStage'
import type { PlacesCard } from '@/types/yearReview'
import { PLACE_COLORS } from '@/utils/everyColor'

const props = defineProps<{ card: PlacesCard }>()

const { t } = useI18n()
const { count } = usePosterFormat()
const copy = useCardCopy()
const stage = usePosterStage()

const top = computed(() => props.card.places[0])
const free = computed(() => Math.ceil(props.card.places.length / 2))
const cap = computed(() => (stage.height < 500 ? 27 : 36))
const columns = computed(() => {
  const most = Math.max(1, ...props.card.places.map((place) => place.count))
  const list = props.card.places.map((place, index) => {
    const share = place.count / most
    return { ...place, color: PLACE_COLORS[index % PLACE_COLORS.length], share, height: 17 + share * 48 }
  })
  if (stage.tall) {
    return list
  }
  return list
    .toReversed()
    .map((place, index) => (index < free.value ? { ...place, height: Math.min(cap.value, place.height) } : place))
})
const headline = computed(() =>
  stage.tall ? undefined : { width: `calc(${((free.value / props.card.places.length) * 100).toFixed(1)}cqw - 56px)` },
)
const lines = computed(() => ((top.value?.name.length ?? 0) > 14 ? 3 : 2))
</script>

<template>
  <section class="absolute inset-0 bg-white">
    <div
      v-if="!stage.tall"
      class="absolute inset-0 grid items-start gap-2.5"
      :style="{ gridTemplateColumns: `repeat(${columns.length}, minmax(0, 1fr))` }"
    >
      <div v-for="(place, index) in columns" :key="place.id" class="min-w-0">
        <div
          class="every-color-hang"
          :style="{
            height: `${place.height.toFixed(1)}cqh`,
            backgroundColor: place.color,
            animationDelay: `${index * 0.1}s`,
          }"
        >
          <PosterPhoto :photo="place.photo" />
        </div>
        <PosterText as="p" plain :text="place.name" class="px-2.5 pt-2.5 text-[min(4.3cqw,7cqh,60px)] leading-[0.9]" />
        <p class="px-2.5 pt-1 text-[clamp(16px,3.3cqh,26px)] leading-none">
          {{ t('webui.every_color.cards.photos', { count: count(place.count) }, place.count) }}
        </p>
      </div>
    </div>
    <div v-else class="absolute inset-x-0 top-[74px] grid gap-1.5">
      <div v-for="(place, index) in columns" :key="place.id" class="flex items-center gap-3 pr-5">
        <div
          class="every-color-grow h-[10.4cqh] shrink-0"
          :style="{
            width: `${(14 + place.share * 48).toFixed(1)}cqw`,
            backgroundColor: place.color,
            animationDelay: `${index * 0.1}s`,
          }"
        >
          <PosterPhoto :photo="place.photo" />
        </div>
        <div class="min-w-0 flex-1">
          <PosterText as="p" plain :text="place.name" class="text-[32px] leading-[0.86]" />
          <p class="text-[21px] leading-none">{{ count(place.count) }}</p>
        </div>
      </div>
    </div>
    <div v-if="top" class="absolute bottom-7 left-10 poster-tall:right-5 poster-tall:left-5" :style="headline">
      <PosterText
        :lines="lines"
        :text="copy.title(card)"
        class="text-[min(14.5cqw,22cqh)] poster-tall:text-[min(26cqw,12cqh)]"
      />
      <p class="poster-copy mt-3.5">
        {{ copy.text(card) }}
      </p>
    </div>
  </section>
</template>
