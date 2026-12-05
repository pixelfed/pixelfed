<script setup lang="ts">
import { computed } from 'vue'
import Avatar from '@/components/Avatar.vue'
import CollectionCover from '@/components/CollectionCover.vue'
import { useFeedSettings } from '@/composables/useFeedSettings'
import type { CollectionThumbnail, CollectionWithPreviews } from '@/types/pixelfed'
import { collectionHidden } from '@/utils/collections'
import { pluralize } from '@/utils/format'

const props = defineProps<{
  collection: CollectionWithPreviews
}>()

const { settings } = useFeedSettings()

const hidden = computed(() => collectionHidden(props.collection, settings.value.blurSensitive))
const previews = computed<CollectionThumbnail[]>(() => props.collection.previews ?? [])
const mosaic = computed(() => previews.value.length >= 4)
const title = computed(() => props.collection.title?.trim() || 'Untitled')
const meta = computed(
  () => `${props.collection.account.acct} · ${pluralize(props.collection.post_count, 'post', 'posts')}`,
)

function cellHidden(thumb: CollectionThumbnail): boolean {
  return props.collection.sensitive || (settings.value.blurSensitive && !!thumb.sensitive)
}
</script>

<template>
  <RouterLink
    :to="{ name: 'collection', params: { id: collection.id } }"
    data-collection-result
    class="flex min-w-0 flex-col gap-2"
  >
    <span
      class="relative block aspect-square w-full overflow-hidden rounded-xl bg-tile"
      :class="mosaic && !(collection.sensitive && hidden) ? 'grid grid-cols-2 grid-rows-2 gap-0.5' : ''"
      :data-mosaic="mosaic ? '' : undefined"
    >
      <CollectionCover
        v-if="!mosaic || (collection.sensitive && hidden)"
        :thumb="collection.thumbnail"
        :hidden="hidden"
      />
      <template v-else>
        <span v-for="index in 4" :key="index" class="relative">
          <CollectionCover :thumb="previews[index - 1]" :hidden="cellHidden(previews[index - 1])" :icon-size="16" />
        </span>
      </template>
    </span>
    <span class="flex min-w-0 flex-col gap-1">
      <span class="truncate text-[15px] leading-tight font-semibold">{{ title }}</span>
      <span class="flex min-w-0 items-center gap-1.5 text-caption text-mute">
        <Avatar :src="collection.account.avatar" :name="collection.account.acct" :size="16" />
        <span class="truncate">{{ meta }}</span>
      </span>
    </span>
  </RouterLink>
</template>
