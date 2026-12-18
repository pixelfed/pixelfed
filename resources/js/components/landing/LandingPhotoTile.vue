<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import type { LandingPhoto } from '@/composables/useLandingContent'
import { formatCount } from '@/utils/format'

defineProps<{ photo: LandingPhoto }>()

const { t } = useI18n()
</script>

<template>
  <RouterLink
    :to="{ name: 'post', params: { username: photo.acct, id: photo.id } }"
    :aria-label="t('webui.landing.photo_label', { name: photo.name, count: formatCount(photo.likes) }, photo.likes)"
    class="group relative block aspect-square overflow-hidden rounded-[14px] bg-tile sm:rounded-[18px]"
  >
    <img
      :src="photo.src"
      :alt="photo.alt"
      loading="lazy"
      decoding="async"
      class="block size-full object-cover transition-transform duration-300 group-hover:scale-[1.03] motion-reduce:transition-none"
      :style="photo.position ? { objectPosition: photo.position } : undefined"
    />
    <span
      aria-hidden="true"
      class="absolute bottom-2 left-2 inline-flex h-6 items-center gap-1 rounded-full bg-black/55 px-2 text-[12px] font-semibold text-white tabular-nums"
    >
      <AppIcon name="heart" :size="12" />
      {{ formatCount(photo.likes) }}
    </span>
  </RouterLink>
</template>
