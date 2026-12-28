<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import PixelPhoto from '@/components/every-color/PixelPhoto.vue'
import PosterPhoto from '@/components/every-color/PosterPhoto.vue'
import PosterText from '@/components/every-color/PosterText.vue'
import { useCardCopy } from '@/composables/useCardCopy'
import { usePosterFormat } from '@/composables/usePosterFormat'
import type { TopPhotoCard } from '@/types/yearReview'

const COLUMNS = [12, 26, 60]

const props = defineProps<{ card: TopPhotoCard; step: number }>()
const emit = defineEmits<{ reveal: [step: number] }>()

const { t } = useI18n()
const { count } = usePosterFormat()
const copy = useCardCopy()

const shown = computed(() => props.step >= COLUMNS.length)
const title = computed(() =>
  shown.value
    ? t('webui.every_color.cards.likes', { count: count(props.card.likes) }, props.card.likes)
    : t('webui.every_color.cards.guess'),
)
const text = computed(() => (shown.value ? copy.text(props.card) : t('webui.every_color.cards.guess_text')))
</script>

<template>
  <section class="absolute inset-0 bg-[#16324f]">
    <PosterPhoto v-if="shown" :photo="card.photo" />
    <PixelPhoto v-else :photo="card.photo" :columns="COLUMNS[step]" :label="t('webui.every_color.cards.guess_alt')" />
    <div
      class="absolute bottom-0 left-0 max-w-[70cqw] bg-white px-10 pt-[26px] pb-[30px] text-black poster-tall:right-0 poster-tall:max-w-none poster-tall:px-5 poster-tall:pt-5 poster-tall:pb-6"
    >
      <PosterText :text="title" class="text-[min(19cqw,30cqh)] poster-tall:text-[min(38cqw,17cqh)]" />
      <div class="mt-[18px] flex flex-wrap items-center gap-x-6 gap-y-3.5">
        <button
          type="button"
          class="relative z-[6] min-h-[54px] bg-black px-6 text-[26px] text-white"
          data-every-color-reveal
          @click="emit('reveal', shown ? 0 : step + 1)"
        >
          {{ shown ? t('webui.every_color.cards.again') : t('webui.every_color.cards.more_pixels') }}
        </button>
        <p v-if="text" class="poster-copy">{{ text }}</p>
      </div>
    </div>
  </section>
</template>
