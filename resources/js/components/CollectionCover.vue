<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import VideoStill from '@/components/VideoStill.vue'
import { cropSrc, cropStyle } from '@/lib/focus'
import type { CollectionThumbnail } from '@/types/pixelfed'
import { blurhashUrl } from '@/utils/blurhash'
import { collectionCoverVideo } from '@/utils/collections'

const props = withDefaults(
  defineProps<{
    thumb: CollectionThumbnail | null
    hidden?: boolean
    aspect?: number
    iconSize?: number
  }>(),
  {
    hidden: false,
    aspect: 1,
    iconSize: 22,
  },
)

const video = computed(() => collectionCoverVideo(props.thumb))
const src = computed(() => (props.thumb && !video.value ? cropSrc(props.thumb) || null : null))
const position = computed(() => cropStyle(props.thumb))
const veil = computed(() => (props.hidden ? blurhashUrl(props.thumb?.blurhash, props.aspect) : null))
</script>

<template>
  <span class="absolute inset-0 bg-tile">
    <template v-if="hidden">
      <img v-if="veil" :src="veil" alt="" data-collection-veil class="absolute inset-0 size-full object-cover" />
      <span
        class="absolute inset-0 flex items-center justify-center"
        :class="veil ? 'bg-black/20 text-white' : 'text-mute'"
      >
        <AppIcon name="eye-off-outline" :size="iconSize" />
        <span class="sr-only">Sensitive content</span>
      </span>
    </template>
    <VideoStill v-else-if="video" :src="video" />
    <img
      v-else-if="src"
      :src="src"
      alt=""
      loading="lazy"
      class="absolute inset-0 size-full object-cover"
      :style="position"
    />
    <span v-else class="absolute inset-0 flex items-center justify-center text-dim">
      <AppIcon name="albums-outline" :size="iconSize" />
    </span>
  </span>
</template>
