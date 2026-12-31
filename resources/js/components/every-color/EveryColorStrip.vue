<script setup lang="ts">
import '@fontsource/sofia-sans-extra-condensed/900.css'
import { useI18n } from 'vue-i18n'
import ColorStripes from '@/components/every-color/ColorStripes.vue'
import { sampleStripes } from '@/utils/everyColor'

defineProps<{ year: number; made?: boolean }>()

const { t } = useI18n()
const colors = sampleStripes(62)
</script>

<template>
  <section
    :aria-label="t('webui.every_color.title', { year })"
    class="relative flex h-[92px] items-center gap-3.5 overflow-hidden rounded-tile bg-tile pr-3.5 text-ink sm:gap-5"
    data-every-color-strip
  >
    <ColorStripes :colors="colors" class="h-[84px] w-[24%] max-w-[230px] shrink-0 self-start" />
    <h2
      class="line-clamp-3 min-w-0 flex-1 font-poster text-[24px] leading-[0.86] font-black tracking-[-0.015em] text-balance uppercase sm:text-[40px]"
    >
      {{ made ? t('webui.every_color.title', { year }) : t('webui.every_color.question_line', { year }) }}
    </h2>
    <RouterLink
      :to="{ name: 'everyColor', params: { year } }"
      class="inline-flex h-touch shrink-0 items-center rounded-full bg-primary px-5 text-[15px] font-semibold text-on-primary after:absolute after:inset-0"
    >
      {{ made ? t('webui.every_color.play') : t('webui.every_color.see_yours') }}
    </RouterLink>
  </section>
</template>
