<script setup lang="ts">
import { computed } from 'vue'
import MediaFill from '@/components/groups/media/MediaFill.vue'
import { mediaAspect } from '@/composables/useMediaAspect'
import type { MediaAttachment } from '@/types/pixelfed'
import { photoLabel } from '@/utils/groups'

const props = defineProps<{
  media: MediaAttachment[]
  height: number
  large?: boolean
}>()

const emit = defineEmits<{
  open: [index: number]
}>()

const shown = computed(() => props.media.slice(0, 4))
const more = computed(() => props.media.length - shown.value.length)
const singleStyle = computed(() => {
  const aspect = Math.min(1.91, Math.max(0.8, mediaAspect(props.media[0])))
  return { aspectRatio: String(aspect), maxHeight: `${props.height}px` }
})

const tile = 'relative block min-h-0 min-w-0 overflow-hidden bg-tile has-[img[data-loaded]]:bg-transparent'
</script>

<template>
  <button
    v-if="shown.length === 1"
    type="button"
    :aria-label="photoLabel(0, media.length, shown[0])"
    :class="tile"
    class="w-full rounded-2xl"
    :style="singleStyle"
    @click="emit('open', 0)"
  >
    <MediaFill :item="shown[0]" :large="large" />
  </button>

  <div
    v-else
    class="grid w-full gap-1 overflow-hidden rounded-2xl"
    :class="
      shown.length === 2
        ? 'grid-cols-2'
        : shown.length === 3
          ? 'grid-cols-[62fr_38fr] grid-rows-2'
          : 'grid-cols-2 grid-rows-2'
    "
    :style="{ height: `${height}px` }"
  >
    <button
      v-for="(item, index) in shown"
      :key="item.id"
      type="button"
      :aria-label="photoLabel(index, media.length, item)"
      :class="[tile, shown.length === 3 && index === 0 ? 'row-span-2' : '']"
      @click="emit('open', index)"
    >
      <MediaFill :item="item" :large="large" />
      <span
        v-if="more > 0 && index === shown.length - 1"
        aria-hidden="true"
        class="absolute inset-0 flex items-center justify-center bg-black/45 text-[28px] font-bold text-white"
      >
        +{{ more }}
      </span>
    </button>
  </div>
</template>
