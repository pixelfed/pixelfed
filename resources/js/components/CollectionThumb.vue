<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import VideoStill from '@/components/VideoStill.vue'
import { useFeedSettings } from '@/composables/useFeedSettings'
import type { Collection } from '@/types/pixelfed'
import {
  collectionCover,
  collectionCoverStyle,
  collectionCoverVideo,
  collectionHidden,
  collectionVeil,
} from '@/utils/collections'

const props = defineProps<{
  collection: Collection
}>()

const { settings } = useFeedSettings()
const cover = computed(() => collectionCover(props.collection))
const video = computed(() => collectionCoverVideo(props.collection.thumbnail))
const hidden = computed(() => collectionHidden(props.collection, settings.value.blurSensitive))
const veil = computed(() => (hidden.value ? collectionVeil(props.collection) : null))
</script>

<template>
  <span
    v-if="hidden"
    data-collection-veil
    class="relative flex size-11 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-tile"
    :class="veil ? 'text-white' : 'text-mute'"
  >
    <img v-if="veil" :src="veil" alt="" class="absolute inset-0 size-full object-cover" />
    <AppIcon name="eye-off-outline" :size="18" class="relative" />
    <span class="sr-only">Sensitive content</span>
  </span>
  <span
    v-else-if="video"
    class="relative block size-11 shrink-0 overflow-hidden rounded-lg bg-tile"
  >
    <VideoStill :src="video" />
  </span>
  <img
    v-else-if="cover"
    :src="cover"
    alt=""
    loading="lazy"
    class="size-11 shrink-0 rounded-lg bg-tile object-cover"
    :style="collectionCoverStyle(collection)"
  />
  <span v-else class="flex size-11 shrink-0 items-center justify-center rounded-lg bg-tile text-dim">
    <AppIcon name="albums-outline" :size="20" />
  </span>
</template>
