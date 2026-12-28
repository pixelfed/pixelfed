<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { useAltTextFormat } from '@/composables/useAltTextFormat'
import type { AltTextPhoto } from '@/types/altText'

defineProps<{ photo: AltTextPhoto }>()

const { t } = useI18n()
const { date } = useAltTextFormat()
</script>

<template>
  <p class="truncate text-small text-mute">
    <strong class="mr-1.5 font-semibold text-ink">{{ date(photo.created_at) }}</strong>
    <template v-if="photo.album > 1">
      {{ t('webui.alt_text.album', { number: photo.position, count: photo.album }) }}
    </template>
    <template v-else>{{ photo.text }}</template>
  </p>
</template>
