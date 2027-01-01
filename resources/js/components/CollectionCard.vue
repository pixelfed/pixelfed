<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import VideoStill from '@/components/VideoStill.vue'
import { useFeedSettings } from '@/composables/useFeedSettings'
import type { Collection } from '@/types/pixelfed'
import {
  collectionCover,
  collectionCoverVideo,
  collectionCoverStyle,
  collectionHidden,
  collectionVeil,
  VISIBILITY_LABELS,
} from '@/utils/collections'
import { pluralize } from '@/utils/format'

const props = withDefaults(
  defineProps<{
    collection: Collection
    variant?: 'rail' | 'dock'
  }>(),
  {
    variant: 'rail',
  },
)

const { settings } = useFeedSettings()
const cover = computed(() => collectionCover(props.collection))
const video = computed(() => collectionCoverVideo(props.collection.thumbnail))
const blurred = computed(() => collectionHidden(props.collection, settings.value.blurSensitive))
const veil = computed(() =>
  blurred.value ? collectionVeil(props.collection, props.variant === 'dock' ? 4 / 5 : 1) : null,
)
const badge = computed(() =>
  props.collection.is_owner && props.collection.visibility !== 'public'
    ? VISIBILITY_LABELS[props.collection.visibility]
    : '',
)
</script>

<template>
  <RouterLink :to="{ name: 'collection', params: { id: collection.id } }" class="flex min-w-0 flex-col gap-2.5">
    <span
      class="relative block overflow-hidden bg-tile"
      :class="variant === 'dock' ? 'aspect-[4/5] rounded-tile' : 'aspect-square rounded-md'"
    >
      <img
        v-if="blurred && veil"
        :src="veil"
        alt=""
        data-collection-veil
        class="absolute inset-0 size-full object-cover"
      />
      <VideoStill v-else-if="video && !blurred" :src="video" />
      <img
        v-else-if="cover && !blurred"
        :src="cover"
        alt=""
        loading="lazy"
        class="absolute inset-0 size-full object-cover"
        :style="collectionCoverStyle(collection)"
      />
      <span v-else-if="!blurred" class="absolute inset-0 flex items-center justify-center text-dim">
        <AppIcon name="albums-outline" :size="36" />
      </span>
      <span
        v-if="blurred"
        class="absolute inset-0 flex items-center justify-center"
        :class="veil ? 'bg-black/25 text-white' : 'text-mute'"
      >
        <AppIcon name="eye-off-outline" :size="28" />
        <span class="sr-only">Sensitive content</span>
      </span>
      <span v-if="(cover || video) && (!blurred || veil)" class="absolute top-3 right-3 text-white drop-shadow">
        <AppIcon name="albums-outline" :size="20" />
      </span>
      <span
        v-if="badge"
        class="absolute top-3 left-3 rounded-full bg-black/60 px-2.5 py-1 text-micro font-semibold text-white"
      >
        {{ badge }}
      </span>
    </span>
    <span class="flex min-w-0 flex-col gap-0.5 px-0.5">
      <span class="truncate font-semibold" :class="variant === 'dock' ? 'text-body-lg' : 'text-[15px]'">
        {{ collection.title || 'Untitled' }}
      </span>
      <span class="text-caption text-mute">{{ pluralize(collection.post_count ?? 0, 'post', 'posts') }}</span>
    </span>
  </RouterLink>
</template>
