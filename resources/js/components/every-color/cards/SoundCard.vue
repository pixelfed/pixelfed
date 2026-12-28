<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import PosterText from '@/components/every-color/PosterText.vue'
import { usePosterStage } from '@/composables/usePosterStage'
import { pluck } from '@/lib/everyColorSong'
import type { SoundCard } from '@/types/yearReview'
import { spread, vivid, wave } from '@/utils/everyColor'

const props = defineProps<{ card: SoundCard }>()

const { t } = useI18n()
const stage = usePosterStage()

const notes = computed(() => {
  const count = Math.min(props.card.colors.length, stage.tall ? 11 : 22)
  return spread(props.card.colors, count).map((color, index) => ({
    height: `${wave(index / count, 66, 100).toFixed(1)}%`,
    backgroundColor: vivid(color),
  }))
})
</script>

<template>
  <section class="absolute inset-0 bg-white text-black">
    <div class="absolute inset-x-0 top-0 z-[6] flex h-[58cqh] items-start poster-tall:h-[50cqh] poster-squat:h-[46cqh]">
      <button
        v-for="(note, index) in notes"
        :key="index"
        type="button"
        :aria-label="t('webui.every_color.cards.note', { number: index + 1 })"
        class="min-w-0 flex-1 origin-top transition-transform duration-500 ease-[cubic-bezier(0.2,1.8,0.4,1)] active:scale-y-[1.12] active:duration-75 motion-reduce:transition-none"
        :style="note"
        @click="pluck(index, notes.length)"
      />
    </div>
    <div
      class="absolute inset-x-10 bottom-7 flex items-end justify-between gap-8 poster-tall:inset-x-5 poster-tall:flex-col poster-tall:items-start poster-tall:gap-4"
    >
      <PosterText
        :text="t('webui.every_color.cards.sound')"
        class="min-w-0 flex-1 text-[min(15.5cqw,25cqh)] poster-tall:w-full poster-tall:flex-none poster-tall:text-[min(30cqw,13cqh)]"
      />
      <p class="poster-copy max-w-[9.5em] shrink-0 text-right poster-tall:max-w-none poster-tall:text-left">
        {{ t('webui.every_color.cards.sound_text') }}
      </p>
    </div>
  </section>
</template>
