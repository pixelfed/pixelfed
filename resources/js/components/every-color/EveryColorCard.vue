<script setup lang="ts">
import '@fontsource/sofia-sans-extra-condensed/900.css'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import ColorStripes from '@/components/every-color/ColorStripes.vue'
import { sampleStripes } from '@/utils/everyColor'

defineProps<{ year: number }>()
const emit = defineEmits<{ close: [] }>()

const { t } = useI18n()
const colors = sampleStripes(112)
</script>

<template>
  <section
    :aria-label="t('webui.every_color.title', { year })"
    class="@container relative overflow-hidden rounded-tile bg-tile text-ink"
    data-every-color-invite
  >
    <ColorStripes :colors="colors" :low="52" class="absolute inset-x-0 top-0 h-[150px] @md:h-32" />
    <button
      type="button"
      :aria-label="t('webui.every_color.hide_card')"
      class="absolute top-2 right-2 z-10 flex size-touch items-center justify-center"
      data-every-color-invite-close
      @click="emit('close')"
    >
      <span class="flex size-9 items-center justify-center rounded-full bg-tile">
        <AppIcon name="close" :size="20" />
      </span>
    </button>
    <div class="flex flex-wrap items-end justify-between gap-x-3 gap-y-4 px-5 pt-[164px] pb-5 @md:pt-[142px]">
      <h2
        class="font-poster text-[15.5cqw] leading-[0.8] font-black tracking-[-0.02em] whitespace-pre-line uppercase @md:text-[62px] [:root:not(:lang(en))_&]:text-[11cqw] [:root:not(:lang(en))_&]:leading-[0.95] @md:[:root:not(:lang(en))_&]:text-[44px]"
      >
        {{ t('webui.every_color.question', { year }) }}
      </h2>
      <RouterLink
        :to="{ name: 'everyColor', params: { year } }"
        class="inline-flex h-touch items-center rounded-full bg-primary px-5 text-[15px] font-semibold text-on-primary after:absolute after:inset-0"
      >
        {{ t('webui.every_color.see_yours') }}
      </RouterLink>
    </div>
  </section>
</template>
