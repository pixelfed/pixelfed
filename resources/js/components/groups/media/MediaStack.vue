<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppIcon from '@/components/AppIcon.vue'
import MediaFill from '@/components/groups/media/MediaFill.vue'
import { mediaAspect } from '@/composables/useMediaAspect'
import type { MediaAttachment } from '@/types/pixelfed'
import { photoLabel } from '@/utils/groups'
const { t } = useI18n()

const props = withDefaults(
  defineProps<{
    media: MediaAttachment[]
    height: number
    all?: boolean
  }>(),
  {
    all: false,
  },
)

const emit = defineEmits<{
  open: [index: number]
}>()

const shown = computed(() => (props.all ? props.media : props.media.slice(0, 1)))

function frame(item: MediaAttachment) {
  return props.all
    ? { aspectRatio: String(Math.min(2.5, Math.max(0.5, mediaAspect(item)))), maxHeight: '80vh' }
    : { height: `${props.height}px` }
}
</script>

<template>
  <div class="flex flex-col gap-2">
    <button
      v-for="(item, index) in shown"
      :key="item.id"
      type="button"
      :aria-label="photoLabel(index, media.length)"
      class="relative block w-full overflow-hidden rounded-2xl bg-tile has-[img[data-loaded]]:bg-transparent"
      :style="frame(item)"
      @click="emit('open', index)"
    >
      <MediaFill :item="item" :large="all" fit="contain" />
      <span
        v-if="!all && media.length > 1"
        class="absolute top-2.5 right-2.5 flex h-[26px] items-center gap-1 rounded-full bg-black/55 px-2.5 text-caption font-semibold text-white"
      >
        <AppIcon name="images-outline" :size="14" />
        {{ media.length }}
        <span class="sr-only">{{ t('webui.groups.media_stack.photos') }}</span>
      </span>
    </button>
  </div>
</template>
