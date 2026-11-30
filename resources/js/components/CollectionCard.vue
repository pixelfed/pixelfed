<script setup lang="ts">
import { computed } from 'vue'
import AppIcon from '@/components/AppIcon.vue'
import type { Collection } from '@/types/pixelfed'
import { collectionCover, VISIBILITY_LABELS } from '@/utils/collections'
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

const cover = computed(() => collectionCover(props.collection))
const blurred = computed(() => props.collection.sensitive && !props.collection.is_owner)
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
        v-if="cover"
        :src="cover"
        alt=""
        loading="lazy"
        class="absolute inset-0 size-full object-cover"
        :class="blurred ? 'scale-110 blur-xl' : ''"
      />
      <span v-else class="absolute inset-0 flex items-center justify-center text-dim">
        <AppIcon name="albums-outline" :size="36" />
      </span>
      <span v-if="blurred" class="absolute inset-0 flex items-center justify-center text-white">
        <AppIcon name="eye-off-outline" :size="28" />
      </span>
      <span v-if="cover" class="absolute top-3 right-3 text-white drop-shadow">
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
