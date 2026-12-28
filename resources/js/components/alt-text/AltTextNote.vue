<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { AltTextQueue } from '@/composables/useAltText'
import { usePosterFormat } from '@/composables/usePosterFormat'
import { useSiteConfig } from '@/composables/useSiteConfig'
import type { AltTextPhoto } from '@/types/altText'

const props = defineProps<{ photo: AltTextPhoto; queue: AltTextQueue }>()

const { t } = useI18n()
const { count } = usePosterFormat()
const { limits } = useSiteConfig()
const length = computed(() => props.queue.textOf(props.photo).length)
</script>

<template>
  <span v-if="photo.id in queue.errors" :id="`alt-error-${photo.id}`" role="alert" class="text-small text-like">
    {{ queue.errors[photo.id] }}
  </span>
  <span v-else class="text-caption text-mute tabular-nums">
    {{ length ? t('webui.alt_text.length', { count: count(length), max: count(limits.altTextLength) }) : '' }}
  </span>
</template>
