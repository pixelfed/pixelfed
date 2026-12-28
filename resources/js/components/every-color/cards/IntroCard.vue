<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import ColorStripes from '@/components/every-color/ColorStripes.vue'
import PosterText from '@/components/every-color/PosterText.vue'
import { usePosterStage } from '@/composables/usePosterStage'
import type { IntroCard } from '@/types/yearReview'
import { vividAll } from '@/utils/everyColor'

const props = defineProps<{ card: IntroCard }>()

const { t } = useI18n()
const stage = usePosterStage()
const colors = computed(() => vividAll(props.card.stripes))
</script>

<template>
  <section class="absolute inset-0 bg-white">
    <ColorStripes
      :colors="colors"
      :low="stage.tall ? 32 : 34"
      :high="stage.tall ? 51 : 53"
      animate
      class="absolute inset-0"
    />
    <PosterText
      :text="t('webui.every_color.cards.intro')"
      :tall-lines="4"
      class="absolute inset-x-10 bottom-7 text-[min(18.4cqw,36cqh)] poster-tall:inset-x-5 poster-tall:text-[min(34cqw,15cqh)]"
    />
  </section>
</template>
