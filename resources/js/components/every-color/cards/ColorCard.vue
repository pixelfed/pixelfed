<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import PosterPhoto from '@/components/every-color/PosterPhoto.vue'
import PosterText from '@/components/every-color/PosterText.vue'
import { useCardCopy } from '@/composables/useCardCopy'
import { usePosterStage } from '@/composables/usePosterStage'
import type { ColorCard } from '@/types/yearReview'
import { inkOn, namedColor } from '@/utils/everyColor'

const props = defineProps<{ card: ColorCard }>()

const { t } = useI18n()
const copy = useCardCopy()
const stage = usePosterStage()

const color = computed(() => namedColor(props.card.name, props.card.hex))
const text = computed(() => copy.text(props.card))
const columns = computed(() => Math.min(props.card.photos.length, stage.tall ? 2 : 4))
</script>

<template>
  <section class="absolute inset-0 flex flex-col" :style="{ backgroundColor: color, color: inkOn(color) }">
    <div class="mx-10 mt-[72px] mb-5 flex min-h-0 flex-1 items-center justify-center poster-tall:mx-5">
      <PosterText
        :text="t(`webui.every_color.colors.${card.name}`)"
        :lines="1"
        bounded
        class="every-color-rise w-full text-center text-[min(60cqw,78cqh)] poster-tall:text-[min(78cqw,46cqh)]"
      />
    </div>
    <div class="flex shrink-0 flex-col gap-[18px] px-10 pb-8 poster-tall:px-5 poster-tall:pb-6">
      <p class="poster-copy">{{ text }}</p>
      <div v-if="columns" class="grid gap-3" :style="{ gridTemplateColumns: `repeat(${columns}, minmax(0, 1fr))` }">
        <div
          v-for="photo in card.photos"
          :key="photo.id"
          class="h-[17cqh] bg-black/15 poster-tall:h-[13cqh] poster-tall:last:odd:col-span-full"
        >
          <PosterPhoto :photo="photo" />
        </div>
      </div>
    </div>
  </section>
</template>
