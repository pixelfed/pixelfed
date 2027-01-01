<script setup lang="ts">
import { computed } from 'vue'
import MediaFill from '@/components/groups/media/MediaFill.vue'
import type { MediaAttachment } from '@/types/pixelfed'
import { photoLabel } from '@/utils/groups'

const props = withDefaults(
  defineProps<{
    media: MediaAttachment[]
    size: number
    grid?: boolean
  }>(),
  {
    grid: false,
  },
)

const emit = defineEmits<{
  open: [index: number]
}>()

const shown = computed(() => (props.grid ? props.media : props.media.slice(0, 4)))
const more = computed(() => props.media.length - shown.value.length)
</script>

<template>
  <div v-if="grid" class="grid grid-cols-3 gap-1 overflow-hidden rounded-2xl">
    <button
      v-for="(item, index) in shown"
      :key="item.id"
      type="button"
      :aria-label="photoLabel(index, media.length, item)"
      class="relative block aspect-square overflow-hidden bg-tile has-[img[data-loaded]]:bg-transparent"
      @click="emit('open', index)"
    >
      <MediaFill :item="item" large />
    </button>
  </div>

  <div v-else class="flex flex-wrap gap-1.5">
    <button
      v-for="(item, index) in shown"
      :key="item.id"
      type="button"
      :aria-label="photoLabel(index, media.length, item)"
      class="relative block shrink-0 overflow-hidden rounded-xl bg-tile has-[img[data-loaded]]:bg-transparent"
      :style="{ width: `${size}px`, height: `${size}px` }"
      @click="emit('open', index)"
    >
      <MediaFill :item="item" />
      <span
        v-if="more > 0 && index === shown.length - 1"
        aria-hidden="true"
        class="absolute inset-0 flex items-center justify-center bg-black/45 text-[18px] font-bold text-white"
      >
        +{{ more }}
      </span>
    </button>
  </div>
</template>
